<?php

/** Background job protocol for slow inventory reads.
 *
 *  The WebView and the AOT PHP runtime share one UI thread. Instead of blocking
 *  that thread on large command output (Homebrew/apt packages, launchd/systemd
 *  units), the browser starts a detached worker through shell_exec. Workers
 *  record their PID and a native watcher pushes async_job_done when the done
 *  marker appears; a 5-second poll remains as a fallback.
 */

function typephp_async_job_dir(): string
{
    $dir = typephp_home_dir() . '/.typephp/flyenv-jobs';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return is_dir($dir) ? $dir : '';
}

function typephp_async_job_valid_id(string $id): bool
{
    return preg_match('/^[0-9]{10}_[a-f0-9]{13}$/D', $id) === 1;
}

function typephp_async_job_remove(string $id, string $dir): void
{
    if (!typephp_async_job_valid_id($id) || $dir === '') {
        return;
    }
    foreach (['.state', '.done', '.pid', '.out0', '.out1', '.out2'] as $suffix) {
        $file = $dir . '/' . $id . $suffix;
        if (is_file($file)) {
            unlink($file);
        }
    }
}

/** Terminate a timed-out or abandoned worker using its recorded PID. */
function typephp_async_job_kill(string $id, string $dir): void
{
    if (!typephp_async_job_valid_id($id) || $dir === '') {
        return;
    }
    $pidFile = $dir . '/' . $id . '.pid';
    if (!is_file($pidFile)) {
        return;
    }
    $pid = (int)trim((string)file_get_contents($pidFile));
    if ($pid < 2 || $pid > 4194304) {
        return;
    }
    if (typephp_is_windows()) {
        @shell_exec('taskkill /T /F /PID ' . $pid . ' 2>&1');
    } else {
        @shell_exec('kill -TERM ' . $pid . ' 2>/dev/null');
    }
}

/** Kill active workers owned by the exiting GUI process and clean their files. */
function typephp_async_cleanup_all(): void
{
    $dir = typephp_home_dir() . '/.typephp/flyenv-jobs';
    if (!is_dir($dir)) {
        return;
    }
    $owner = getmypid();
    $states = glob($dir . '/*.state');
    if (!is_array($states)) {
        return;
    }
    foreach ($states as $stateFile) {
        $id = str_replace('.state', '', basename((string)$stateFile));
        if (!typephp_async_job_valid_id($id) || is_file($dir . '/' . $id . '.done')) {
            continue;
        }
        $meta = typephp_async_job_read_meta($stateFile);
        if (isset($meta['owner']) && (int)$meta['owner'] === $owner) {
            typephp_async_job_kill($id, $dir);
            typephp_async_job_remove($id, $dir);
        }
    }
}

function typephp_async_job_read_meta(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $meta = json_decode((string)file_get_contents($file), true);
    return is_array($meta) ? $meta : [];
}

/** Detach the worker into its own session so shell_exec returns at once and
 *  the worker survives WebView / GUI process exit. */
function typephp_async_spawn(string $script): void
{
    if (typephp_is_windows()) {
        $inner = (string)base64_encode(typephp_utf16le(
            '[Console]::OutputEncoding=[System.Text.Encoding]::UTF8;' . $script
        ));
        $launcher = 'Start-Process -FilePath "powershell" -ArgumentList '
            . '@("-NoProfile","-NonInteractive","-EncodedCommand",'
            . typephp_ps_quote($inner) . ') -WindowStyle Hidden';
        shell_exec('powershell -NoProfile -NonInteractive -EncodedCommand '
            . (string)base64_encode(typephp_utf16le($launcher)));
        return;
    }
    $guard = 'my $c=shift; my $pid=fork(); '
        . 'if(!$pid){setsid(); open STDIN,"</dev/null"; open STDOUT,">/dev/null"; open STDERR,">/dev/null"; '
        . 'exec "/bin/sh","-c",$c; exit 127;} exit 0;';
    shell_exec('/usr/bin/perl -MPOSIX=setsid -e ' . escapeshellarg($guard) . ' ' . escapeshellarg($script));
}

/** Assemble a PowerShell worker that writes up to three output files and a done marker. */
function typephp_async_ps_worker(string $cmd0, string $cmd1, string $out0,
                                 string $out1, string $done, string $cmd2 = '',
                                 string $out2 = '', string $pidFile = ''): string
{
    $script = $pidFile !== ''
        ? '$PID | Out-File -LiteralPath ' . typephp_ps_quote($pidFile) . ' -Encoding ascii; '
        : '';
    $script .= '& { ' . $cmd0 . ' } | Out-File -LiteralPath ' . typephp_ps_quote($out0) . ' -Encoding utf8; '
        . '& { ' . $cmd1 . ' } | Out-File -LiteralPath ' . typephp_ps_quote($out1) . ' -Encoding utf8; ';
    if ($cmd2 !== '' && $out2 !== '') {
        $script .= '& { ' . $cmd2 . ' } | Out-File -LiteralPath ' . typephp_ps_quote($out2) . ' -Encoding utf8; ';
    }
    return $script . "'1' | Out-File -LiteralPath " . typephp_ps_quote($done) . ' -Encoding ascii';
}

/** Build the detached script for package inventory probes. */
function typephp_async_package_script(string $out0, string $out1, string $done,
                                      string $pidFile): array
{
    if (typephp_is_windows()) {
        $bin = typephp_cmd_available('winget');
        $cmd0 = typephp_win_installed_ps();
        $cmd1 = $bin !== ''
            ? '& ' . typephp_ps_quote($bin) . ' upgrade --accept-source-agreements 2>&1'
            : '';
        return ['script' => typephp_async_ps_worker($cmd0, $cmd1, $out0, $out1, $done,
            '', '', $pidFile), 'bin' => $bin];
    }
    $bin = '';
    if (typephp_is_macos()) {
        $bin = typephp_brew_binary();
        $cmd0 = $bin !== ''
            ? typephp_timeout_cmd('30s', typephp_brew_env() . escapeshellarg($bin) . ' list --formula --versions 2>/dev/null')
            : 'true';
        $cmd1 = $bin !== ''
            ? typephp_timeout_cmd('30s', typephp_brew_env() . escapeshellarg($bin) . ' outdated --formula 2>/dev/null')
            : 'true';
    } else {
        $dpkg = trim((string)shell_exec('command -v dpkg 2>/dev/null'));
        $apt = trim((string)shell_exec('command -v apt-get 2>/dev/null'));
        $bin = $dpkg;
        $cmd0 = $dpkg !== '' ? typephp_timeout_cmd('30s', escapeshellarg($dpkg) . ' -l 2>/dev/null') : 'true';
        $cmd1 = $apt !== '' ? typephp_timeout_cmd('30s', 'apt list --upgradable 2>&1') : 'true';
    }
    $script = 'echo $$ > ' . escapeshellarg($pidFile) . '; '
        . $cmd0 . ' > ' . escapeshellarg($out0) . ' 2>/dev/null; '
        . $cmd1 . ' > ' . escapeshellarg($out1) . ' 2>/dev/null; '
        . 'echo 1 > ' . escapeshellarg($done);
    return ['script' => $script, 'bin' => $bin];
}

/** Build the detached script for systemd / launchd / Windows service inventory. */
function typephp_async_service_script(string $out0, string $out1, string $done,
                                      string $pidFile): array
{
    if (typephp_is_windows()) {
        $cmd0 = 'Get-Service -ErrorAction SilentlyContinue | ForEach-Object { '
            . '$_.Name + [char]9 + $_.DisplayName + [char]9 + $_.Status }';
        return ['script' => typephp_async_ps_worker($cmd0, '', $out0, $out1, $done,
            '', '', $pidFile), 'bin' => 'sc.exe'];
    }
    $bin = trim((string)shell_exec(
        typephp_is_macos() ? 'command -v launchctl 2>/dev/null' : 'command -v systemctl 2>/dev/null'
    ));
    if ($bin === '') {
        $cmd0 = 'true';
        $cmd1 = 'true';
    } else if (typephp_is_macos()) {
        $cmd0 = typephp_timeout_cmd('15s', escapeshellarg($bin) . ' list 2>/dev/null');
        $cmd1 = 'true';
    } else {
        $cmd0 = typephp_timeout_cmd('15s', escapeshellarg($bin) . ' list-units --type=service --all --no-pager --no-legend 2>&1');
        $cmd1 = typephp_timeout_cmd('15s', escapeshellarg($bin) . ' --user list-units --type=service --all --no-pager --no-legend 2>&1');
    }
    $script = 'echo $$ > ' . escapeshellarg($pidFile) . '; '
        . $cmd0 . ' > ' . escapeshellarg($out0) . ' 2>/dev/null; '
        . $cmd1 . ' > ' . escapeshellarg($out1) . ' 2>/dev/null; '
        . 'echo 1 > ' . escapeshellarg($done);
    return ['script' => $script, 'bin' => $bin];
}

/** Build the detached script for Docker version / ps / images inventory. */
function typephp_async_docker_script(string $out0, string $out1,
                                     string $out2, string $done,
                                     string $pidFile): array
{
    $bin = typephp_cmd_available('docker');
    $psFormat = '{{.ID}}\t{{.Names}}\t{{.Image}}\t{{.Status}}\t{{.State}}\t{{.Ports}}';
    $imagesFormat = '{{.Repository}}\t{{.Tag}}\t{{.ID}}\t{{.Size}}';
    if ($bin === '') {
        $empty = 'true';
        if (typephp_is_windows()) {
            return ['script' => typephp_async_ps_worker('', '', $out0, $out1, $done,
                '', $out2, $pidFile), 'bin' => ''];
        }
        return ['script' => 'echo $$ > ' . escapeshellarg($pidFile) . '; '
            . $empty . ' > ' . escapeshellarg($out0) . ' 2>/dev/null; '
            . $empty . ' > ' . escapeshellarg($out1) . ' 2>/dev/null; '
            . $empty . ' > ' . escapeshellarg($out2) . ' 2>/dev/null; '
            . 'echo 1 > ' . escapeshellarg($done), 'bin' => ''];
    }
    $q = escapeshellarg($bin);
    $cmd0 = typephp_timeout_cmd('5s', $q . ' version --format ' . escapeshellarg('{{.Server.Version}}') . ' 2>&1');
    $cmd1 = typephp_timeout_cmd('10s', $q . ' ps -a --format ' . escapeshellarg($psFormat) . ' 2>&1');
    $cmd2 = typephp_timeout_cmd('10s', $q . ' images --format ' . escapeshellarg($imagesFormat) . ' 2>&1');
    if (typephp_is_windows()) {
        return ['script' => typephp_async_ps_worker($cmd0, $cmd1, $out0, $out1, $done,
            $cmd2, $out2, $pidFile), 'bin' => $bin];
    }
    return ['script' => 'echo $$ > ' . escapeshellarg($pidFile) . '; '
        . $cmd0 . ' > ' . escapeshellarg($out0) . ' 2>/dev/null; '
        . $cmd1 . ' > ' . escapeshellarg($out1) . ' 2>/dev/null; '
        . $cmd2 . ' > ' . escapeshellarg($out2) . ' 2>/dev/null; '
        . 'echo 1 > ' . escapeshellarg($done), 'bin' => $bin];
}

/** Start a background inventory job; returns immediately with a job id.
 *  A warm cache returns state=done without spawning any process. */
function typephp_async_job_start(array $payload): array
{
    $kind = isset($payload['kind']) ? (string)$payload['kind'] : '';
    $cacheKeys = [
        'package_inventory' => ['apt', 60],
        'service_inventory' => ['systemd', 10],
        'docker_inventory' => ['docker', 10],
    ];
    if (!isset($cacheKeys[$kind])) {
        return ['state' => 'failed', 'error' => 'unknown async job kind: ' . $kind];
    }
    $cacheKey = $cacheKeys[$kind][0];
    $ttl = $cacheKeys[$kind][1];
    $force = typephp_cache_force($payload);
    if (!$force) {
        $cached = typephp_cache_get($cacheKey, $ttl);
        if (count($cached) > 0) {
            return ['state' => 'done', 'cached' => true, 'kind' => $kind, 'result' => $cached];
        }
    }
    $dir = typephp_async_job_dir();
    if ($dir === '') {
        return ['state' => 'failed', 'error' => 'cannot create async job directory'];
    }

    // Reuse an existing live job for the same kind to avoid duplicate workers.
    $states = glob($dir . '/*.state');
    if (is_array($states)) {
        foreach ($states as $stateFile) {
            $existingId = str_replace('.state', '', basename((string)$stateFile));
            if (!typephp_async_job_valid_id($existingId)) {
                continue;
            }
            if (is_file($dir . '/' . $existingId . '.done')) {
                continue;
            }
            $meta = typephp_async_job_read_meta($stateFile);
            if (($meta['kind'] ?? '') !== $kind) {
                continue;
            }
            $started = isset($meta['started']) ? (int)$meta['started'] : 0;
            if (time() - $started <= 180) {
                return ['state' => 'running', 'job_id' => $existingId, 'kind' => $kind, 'reused' => true];
            }
            typephp_async_job_kill($existingId, $dir);
            typephp_async_job_remove($existingId, $dir);
        }
    }

    $id = (string)time() . '_' . uniqid();
    $out0 = $dir . '/' . $id . '.out0';
    $out1 = $dir . '/' . $id . '.out1';
    $out2 = $dir . '/' . $id . '.out2';
    $done = $dir . '/' . $id . '.done';
    $pidFile = $dir . '/' . $id . '.pid';
    if ($kind === 'package_inventory') {
        $built = typephp_async_package_script($out0, $out1, $done, $pidFile);
    } else if ($kind === 'service_inventory') {
        $built = typephp_async_service_script($out0, $out1, $done, $pidFile);
    } else {
        $built = typephp_async_docker_script($out0, $out1, $out2, $done, $pidFile);
    }
    $meta = ['kind' => $kind, 'started' => time(), 'owner' => getmypid(), 'bin' => $built['bin']];

    file_put_contents($dir . '/' . $id . '.state', (string)json_encode($meta), LOCK_EX);
    typephp_async_spawn($built['script']);
    return ['state' => 'running', 'job_id' => $id, 'kind' => $kind];
}

/** Poll a background job; parses worker output once its done marker appears. */
function typephp_async_job_status(array $payload): array
{
    $id = isset($payload['job_id']) ? (string)$payload['job_id'] : '';
    if (!typephp_async_job_valid_id($id)) {
        return ['state' => 'failed', 'error' => 'invalid job id'];
    }
    $dir = typephp_async_job_dir();
    if ($dir === '') {
        return ['state' => 'failed', 'error' => 'cannot access async job directory'];
    }
    $stateFile = $dir . '/' . $id . '.state';
    $doneFile = $dir . '/' . $id . '.done';
    if (!is_file($stateFile)) {
        return ['state' => 'failed', 'error' => 'job expired'];
    }
    $meta = typephp_async_job_read_meta($stateFile);
    $started = isset($meta['started']) ? (int)$meta['started'] : time();
    if (!is_file($doneFile)) {
        if (time() - $started > 180) {
            typephp_async_job_kill($id, $dir);
            typephp_async_job_remove($id, $dir);
            return ['state' => 'failed', 'error' => 'background job timed out'];
        }
        return ['state' => 'running', 'job_id' => $id, 'kind' => ($meta['kind'] ?? '')];
    }

    $kind = ($meta['kind'] ?? '');
    $out0File = $dir . '/' . $id . '.out0';
    $out1File = $dir . '/' . $id . '.out1';
    $out0 = is_file($out0File) ? (string)file_get_contents($out0File) : '';
    $out1 = is_file($out1File) ? (string)file_get_contents($out1File) : '';
    $out2File = $dir . '/' . $id . '.out2';
    $out2 = is_file($out2File) ? (string)file_get_contents($out2File) : '';
    if (strpos($out0, "\xEF\xBB\xBF") === 0) {
        $out0 = substr($out0, 3);
    }
    if (strpos($out1, "\xEF\xBB\xBF") === 0) {
        $out1 = substr($out1, 3);
    }
    if (strpos($out2, "\xEF\xBB\xBF") === 0) {
        $out2 = substr($out2, 3);
    }
    $bin = ($meta['bin'] ?? '');

    if ($kind === 'package_inventory') {
        if (typephp_is_macos() && $bin === '') {
            $bin = typephp_brew_binary();
        }
        $result = typephp_build_apt_result($out0, $out1, $bin);
        typephp_cache_set('apt', $result);
    } else if ($kind === 'service_inventory') {
        $userOut = typephp_is_macos() ? $out0 : $out1;
        $result = typephp_build_systemd_result($out0, $userOut, $bin);
        typephp_cache_set('systemd', $result);
    } else if ($kind === 'docker_inventory') {
        $result = typephp_parse_docker_inventory($out0, $out1, $out2, $bin);
        typephp_cache_set('docker', $result);
    } else {
        typephp_async_job_remove($id, $dir);
        return ['state' => 'failed', 'error' => 'unknown job kind'];
    }
    typephp_async_job_remove($id, $dir);
    return ['state' => 'done', 'job_id' => $id, 'kind' => $kind, 'result' => $result];
}
