<?php

/** The embedded runtime can hold extra copies of stdin/out/err. A daemon
 * inheriting any of them would keep launchers waiting for EOF after Box exits.
 * Bash accepts numbered redirections above 9 on both Linux and macOS. */
function typephp_fpm_daemon_command(string $binary, string $config, string $log): string
{
    $cmd = escapeshellarg($binary) . ' -y ' . escapeshellarg($config)
        . ' -D < ' . (typephp_is_windows() ? 'NUL' : '/dev/null') . ' > ' . escapeshellarg($log) . ' 2>&1';
    if (typephp_is_windows()) return $cmd;
    $fds = glob(typephp_is_macos() ? '/dev/fd/*' : '/proc/self/fd/*');
    if (!is_array($fds)) throw new RuntimeException('Cannot enumerate descriptors for FPM');
    foreach ($fds as $file) {
        $fd = (int)basename((string)$file);
        if ($fd > 2) $cmd .= ' ' . $fd . '>&-';
    }
    return '/bin/bash -c ' . escapeshellarg('exec ' . $cmd);
}

/** Start or stop the php-fpm master belonging to one PHP installation. */
function typephp_action_fpm_control(PhpInstallation $install, bool $start, int $expectedPid = 0): array
{
    $masters = typephp_scan_fpm_processes();
    $status = typephp_probe_fpm($install, $masters, false);
    if ($status->ambiguous) {
        return ['ok' => false, 'error' => 'multiple PHP-FPM masters match the selected configuration'];
    }
    $output = '';
    if ($start) {
        if ($status->running) {
            return [
                'ok' => false,
                'error' => 'php-fpm already running (master PID ' . $status->masterPid . ')',
                'status' => $status->toPayload(),
            ];
        }
        if ($status->fpmBinary === '' || $status->confPath === '') {
            return [
                'ok' => false,
                'error' => 'php-fpm binary or php-fpm.conf not found',
                'status' => $status->toPayload(),
            ];
        }
        $check = escapeshellarg($status->fpmBinary) . ' -t -y ' . escapeshellarg($status->confPath) . ' 2>&1';
        try {
            typephp_inventory_output(typephp_timeout_cmd('8s', $check));
        } catch (Throwable $error) {
            return ['ok' => false, 'error' => 'FPM configuration check failed', 'output' => $error->getMessage()];
        }
        // A daemon inheriting shell_exec's pipe can keep the GUI waiting forever.
        $log = (string)@tempnam(sys_get_temp_dir(), 'box-fpm-');
        if ($log === '') return ['ok' => false, 'error' => 'Cannot create FPM startup log'];
        try {
            $cmd = typephp_fpm_daemon_command($status->fpmBinary, $status->confPath, $log);
            typephp_inventory_output(typephp_timeout_cmd('8s', $cmd));
            $output = trim((string)@file_get_contents($log));
        } catch (Throwable $error) {
            return ['ok' => false, 'error' => 'FPM startup failed', 'output' => $error->getMessage()
                . ' ' . substr(trim((string)@file_get_contents($log)), 0, 500)];
        } finally {
            @unlink($log);
        }
    } else {
        if (!$status->running || $status->masterPid <= 0) {
            return [
                'ok' => false,
                'error' => 'php-fpm is not running',
                'status' => $status->toPayload(),
            ];
        }
        if ($expectedPid <= 1 || $expectedPid !== $status->masterPid) {
            return ['ok' => false, 'error' => 'PHP-FPM master changed, refresh before stopping'];
        }
        // Re-read immediately before signalling. Never follow a replacement master.
        clearstatcache(true);
        $current = typephp_probe_fpm($install, typephp_scan_fpm_processes(), false);
        if (!typephp_fpm_same_master($status, $current)
            || (!typephp_is_windows() && !typephp_is_macos()
                && !typephp_fpm_same_file('/proc/' . $status->masterPid . '/exe', $status->fpmBinary))) {
            return ['ok' => false, 'error' => 'PHP-FPM master changed or could not be verified'];
        }
        $output = trim(typephp_shell_exec(
            typephp_is_windows()
                ? 'taskkill /PID ' . $status->masterPid . ' /T /F 2>&1'
                : 'kill -TERM ' . $status->masterPid . ' 2>&1'
        ));
    }
    // The master changes its process title after forking and exits asynchronously.
    $updated = typephp_probe_fpm($install, typephp_scan_fpm_processes(), false);
    for ($attempt = 0; $attempt < 10 && $updated->running !== $start && !$updated->ambiguous; $attempt++) {
        usleep(40000);
        $updated = typephp_probe_fpm($install, typephp_scan_fpm_processes(), false);
    }
    typephp_cache_clear_dynamic();
    $ok = !$updated->ambiguous && $updated->running === $start;
    return [
        'ok' => $ok,
        'error' => $ok ? '' : 'FPM state change not confirmed, refresh the status',
        'action' => $start ? 'start' : 'stop',
        'output' => $output,
        'status' => $updated->toPayload(),
    ];
}
