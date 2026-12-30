<?php

/** Parse version/ps/images output shared by sync and async Docker inventory. */
function typephp_parse_docker_inventory(string $versionOut, string $psOut,
                                        string $imagesOut, string $bin): array
{
    $version = trim($versionOut);
    $result = [
        'available' => $bin !== '',
        'binary' => $bin,
        'version' => $version,
        'socket' => typephp_is_windows()
            ? ((string)getenv('DOCKER_HOST') !== ''
                ? (string)getenv('DOCKER_HOST') : 'npipe:////./pipe/docker_engine')
            : (typephp_is_macos()
                ? (string)getenv('DOCKER_HOST')
                : '/var/run/docker.sock'),
        'containers' => [],
        'images' => [],
        'error' => '',
    ];
    if (strpos(strtolower($version), 'permission denied') !== false) {
        $result['error'] = 'docker daemon access denied (check docker group membership)';
    }
    foreach (explode("\n", $psOut) as $line) {
        $cols = explode("\t", trim((string)$line));
        if (count($cols) < 5 || $cols[0] === '') {
            continue;
        }
        $result['containers'][] = [
            'id' => trim($cols[0]),
            'name' => trim($cols[1]),
            'image' => trim($cols[2]),
            'status' => trim($cols[3]),
            'state' => trim($cols[4]),
            'ports' => isset($cols[5]) ? trim($cols[5]) : '',
        ];
    }
    foreach (explode("\n", $imagesOut) as $line) {
        $cols = explode("\t", trim((string)$line));
        if (count($cols) < 4 || $cols[2] === '') {
            continue;
        }
        $result['images'][] = [
            'repository' => trim($cols[0]),
            'tag' => trim($cols[1]),
            'id' => trim($cols[2]),
            'size' => trim($cols[3]),
        ];
    }
    return $result;
}

/** Read Docker container and image inventory via the local CLI. */
function typephp_cmd_docker(array $payload): array
{
    $cached = typephp_cache_get('docker', typephp_cache_force($payload) ? -1 : 10);
    if (count($cached) > 0) {
        return $cached;
    }
    $bin = typephp_cmd_available('docker');
    if ($bin === '') {
        $result = typephp_parse_docker_inventory('', '', '', '');
        typephp_cache_set('docker', $result);
        return $result;
    }
    $version = typephp_inventory_output(
        typephp_timeout_cmd('5s', escapeshellarg($bin) . ' version --format ' . escapeshellarg('{{.Server.Version}}') . ' 2>&1')
    );
    typephp_job_checkpoint(30);
    $psFormat = '{{.ID}}\t{{.Names}}\t{{.Image}}\t{{.Status}}\t{{.State}}\t{{.Ports}}';
    $ps = typephp_inventory_output(
        typephp_timeout_cmd('10s', escapeshellarg($bin) . ' ps -a --format ' . escapeshellarg($psFormat) . ' 2>&1')
    );
    typephp_job_checkpoint(65);
    $imagesFormat = '{{.Repository}}\t{{.Tag}}\t{{.ID}}\t{{.Size}}';
    $images = typephp_inventory_output(
        typephp_timeout_cmd('10s', escapeshellarg($bin) . ' images --format ' . escapeshellarg($imagesFormat) . ' 2>&1')
    );
    $result = typephp_parse_docker_inventory($version, $ps, $images, $bin);
    if ($result['error'] === '') typephp_cache_set('docker', $result);
    return $result;
}

/** Start, stop or restart one container; target is strictly validated. */
function typephp_docker_control(array $payload, string $action): array
{
    $target = isset($payload['target']) ? (string)$payload['target'] : '';
    if ($target === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', $target) !== 1) {
        return ['ok' => false, 'error' => 'invalid container name or id'];
    }
    $bin = typephp_cmd_available('docker');
    if ($bin === '') {
        return ['ok' => false, 'error' => 'docker not installed'];
    }
    $out = trim(typephp_shell_exec(
        typephp_timeout_cmd('30s', escapeshellarg($bin) . ' ' . $action . ' ' . escapeshellarg($target) . ' 2>&1')
    ));
    $lower = strtolower($out);
    $ok = strpos($lower, 'permission denied') === false
        && strpos($lower, 'error') === false && strpos($lower, 'cannot connect') === false;
    if ($ok) {
        typephp_cache_clear_dynamic();
    }
    return [
        'ok' => $ok,
        'action' => $action,
        'target' => $target,
        'output' => $out,
    ];
}

/** Run a Docker CLI command and capture its real exit code without blocking on prompts. */
function typephp_docker_run(string $cmd, int $timeout): array
{
    if (typephp_is_windows()) {
        return typephp_win_run_status($cmd . ' 2>&1');
    }
    $out = typephp_shell_exec(
        typephp_timeout_cmd((string)$timeout . 's', $cmd . ' 2>&1; echo __TYPEPHP_DOCKER_EXIT:$?')
    );
    $pos = strpos($out, '__TYPEPHP_DOCKER_EXIT:');
    $code = 1;
    if ($pos !== false) {
        $code = (int)trim(substr($out, $pos + strlen('__TYPEPHP_DOCKER_EXIT:')));
        $out = trim(substr($out, 0, $pos));
    }
    if (strlen($out) > 200000) {
        $out = substr($out, strlen($out) - 200000);
    }
    return ['ok' => $code === 0, 'code' => $code, 'output' => $out];
}

/** Read recent output of one container. */
function typephp_docker_logs(array $payload): array
{
    $target = isset($payload['target']) ? (string)$payload['target'] : '';
    if ($target === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', $target) !== 1) {
        return ['ok' => false, 'error' => 'invalid container name or id'];
    }
    $lines = isset($payload['lines']) ? (int)$payload['lines'] : 200;
    if ($lines < 10) {
        $lines = 10;
    }
    if ($lines > 2000) {
        $lines = 2000;
    }
    $cacheKey = 'docker_logs:' . $target . ':' . $lines;
    $cached = typephp_cache_get($cacheKey, typephp_cache_force($payload) ? -1 : 5);
    if (count($cached) > 0) {
        return $cached;
    }
    $bin = typephp_cmd_available('docker');
    if ($bin === '') {
        return ['ok' => false, 'error' => 'docker not installed'];
    }
    $run = typephp_docker_run(
        escapeshellarg($bin) . ' logs --tail ' . $lines . ' ' . escapeshellarg($target),
        20
    );
    $result = [
        'ok' => $run['ok'],
        'target' => $target,
        'lines' => $lines,
        'content' => $run['output'],
    ];
    if ($run['ok']) {
        typephp_cache_set($cacheKey, $result);
    }
    return $result;
}

/** Remove one image or prune dangling/unused images. */
function typephp_docker_image_action(array $payload, string $kind): array
{
    $bin = typephp_cmd_available('docker');
    if ($bin === '') {
        return ['ok' => false, 'error' => 'docker not installed'];
    }
    if ($kind === 'remove') {
        $image = isset($payload['image']) ? (string)$payload['image'] : '';
        if ($image === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:@\/-]*$/D', $image) !== 1
            || strpos($image, '..') !== false) {
            return ['ok' => false, 'error' => 'invalid image reference'];
        }
        $cmd = escapeshellarg($bin) . ' rmi ' . escapeshellarg($image);
    } else {
        $cmd = escapeshellarg($bin) . ' image prune -f';
        if ($kind === 'prune_unused') {
            $cmd .= ' -a';
        }
    }
    $run = typephp_docker_run($cmd, 120);
    if ($run['ok']) {
        typephp_cache_clear_dynamic();
    }
    return [
        'ok' => $run['ok'],
        'action' => $kind,
        'output' => $run['output'],
    ];
}
