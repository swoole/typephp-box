<?php

/** One independent TypePHP request per job. Pass plain data, never a window,
 *  an installation object or a PHPX container owned by the main request. */
function typephp_launch_thread(string $id, string $kind, array $args, float $deadline): array
{
    $cancel = new Std\Thread\Atomic(0);
    $progress = new Std\Thread\Atomic(0);
    $thread = std::thread(
        static function (string $id, string $kind, array $args, float $deadline, Std\Thread\Atomic $cancel, Std\Thread\Atomic $progress): array {
            try {
                typephp_job_checkpoint(5, ['cancel' => $cancel, 'progress' => $progress, 'deadline' => $deadline]);
                $value = typephp_job_execute($kind, $args);
                // Never report cancellation after committing a project registry write.
                if (strpos($kind, 'project') !== 0) {
                    typephp_job_checkpoint(95);
                }
                $reply = ['state' => 'done', 'result' => $value];
            } catch (Throwable $e) {
                $reply = ['state' => 'failed', 'error' => $e->getMessage()];
            }
            // Only queue an event. The UI thread owns join(), results and rendering.
            webview_emit('async_job_done', (string)json_encode(['job_id' => $id, 'kind' => $kind]));
            return $reply;
        },
        $id, $kind, $args, $deadline, $cancel, $progress
    );
    return ['thread' => $thread, 'cancel' => $cancel, 'progress' => $progress];
}

function typephp_job_terminal(array $job, array $reply): array
{
    return array_merge(['job_id' => $job['job_id'], 'kind' => $job['kind'], 'progress' => 100,
        'finished' => microtime(true)], $reply);
}

function typephp_job_collect(array $job): array
{
    $thread = $job['thread'];
    try {
        if (!$thread->join() || $thread->getExitStatus() !== 0) {
            return typephp_job_terminal($job, ['state' => 'failed', 'error' => 'worker exited abnormally']);
        }
        $reply = $thread->getResult();
        if (is_array($reply) && isset($reply['state'])) {
            if (isset($job['reason']) && $reply['state'] !== 'done') {
                $reply = ['state' => $job['reason'] === 'job canceled' ? 'canceled' : 'failed', 'error' => $job['reason']];
            }
            return typephp_job_terminal($job, $reply);
        }
    } catch (Throwable $e) {
        return typephp_job_terminal($job, ['state' => 'failed', 'error' => $e->getMessage()]);
    }
    return typephp_job_terminal($job, ['state' => 'failed', 'error' => 'invalid worker result']);
}

/** Request-local registry. Admission and polling happen on the UI thread.
 *  Reap only completed threads until the event loop has stopped. */
function typephp_thread_jobs(string $op, string $id, string $kind, array $args): array
{
    static $jobs = [];
    $now = microtime(true);
    $active = 0;
    $pending = 0;
    $projectBusy = false;
    $finished = [];
    $warmup = '';
    foreach ($jobs as $key => $entry) {
        if (isset($entry['finished'])) {
            if ($now - $entry['finished'] >= 60) {
                unset($jobs[$key]);
                continue;
            }
            $finished[] = $key;
            continue;
        }
        $expired = $now >= $entry['deadline'];
        $stop = $op === 'shutdown' || ($op === 'cancel' && $key === $id);
        if (isset($entry['thread']) && !$entry['thread']->isAlive()) {
            $jobs[$key] = typephp_job_collect($entry);
            $finished[] = $key;
            continue;
        }
        if (($expired || $stop) && !isset($entry['reason'])) {
            $reason = $expired ? 'background job timed out' : 'job canceled';
            if (!isset($entry['thread'])) {
                $jobs[$key] = typephp_job_terminal($entry, ['state' => $expired ? 'failed' : 'canceled', 'error' => $reason]);
                $finished[] = $key;
                continue;
            }
            $entry['cancel']->set(1);
            $jobs[$key]['reason'] = $reason;
        }
        $pending++;
        if ($entry['kind'] === 'warmup') $warmup = (string)$key;
        if (isset($entry['thread'])) {
            $active++;
            if ($entry['project']) $projectBusy = true;
        }
    }
    if ($op === 'shutdown') {
        // Signal every worker before waiting for any of them.
        foreach ($jobs as $entry) {
            if (isset($entry['thread'])) typephp_job_collect($entry);
        }
        $jobs = [];
        return [];
    }
    // Keep terminal replies for repeated reads without retaining an unbounded history.
    for ($i = 0; $i < count($finished) - 24; $i++) {
        unset($jobs[$finished[$i]]);
    }
    if ($op === 'start') {
        if ($kind === 'warmup' && $warmup !== '') {
            $id = $warmup;
        } else {
            if ($pending >= 16) return ['state' => 'failed', 'error' => 'worker queue full'];
            $id = (string)time() . '_' . uniqid();
            $jobs[$id] = ['job_id' => $id, 'kind' => $kind, 'args' => $args,
                'project' => strpos($kind, 'project') === 0, 'deadline' => $now + 180.0];
        }
    }
    foreach ($jobs as $key => $entry) {
        if ($active >= 3) break;
        if (isset($entry['finished']) || isset($entry['thread']) || ($entry['project'] && $projectBusy)) continue;
        try {
            $handles = typephp_launch_thread((string)$key, $entry['kind'], $entry['args'], $entry['deadline']);
            unset($entry['args']);
            $jobs[$key] = array_merge($entry, $handles);
            $active++;
            if ($entry['project']) $projectBusy = true;
        } catch (Throwable $e) {
            $jobs[$key] = typephp_job_terminal($entry, ['state' => 'failed', 'error' => $e->getMessage()]);
        }
    }
    if (!isset($jobs[$id])) {
        return ['state' => 'failed', 'error' => 'job expired'];
    }
    $job = $jobs[$id];
    if (isset($job['finished'])) return $job;
    $phase = !isset($job['thread']) ? 'queued' : (isset($job['reason']) ? 'canceling' : 'running');
    return ['job_id' => $id, 'kind' => $job['kind'], 'state' => 'running', 'phase' => $phase,
        'progress' => isset($job['progress']) ? $job['progress']->get() : 0];
}
