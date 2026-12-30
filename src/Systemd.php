<?php

/** Parse `launchctl list` output text as read-only service information on macOS. */
function typephp_parse_launchd_units(string $out, string $scope): array
{
    $units = [];
    $lines = explode("\n", $out);
    for ($i = 1; $i < count($lines); $i++) {
        $cols = explode("\t", trim((string)$lines[$i]));
        if (count($cols) < 3 || $cols[2] === '') {
            continue;
        }
        $pid = trim($cols[0]);
        $status = trim($cols[1]);
        $running = $pid !== '-' && preg_match('/^[0-9]+$/D', $pid) === 1;
        $units[] = [
            'unit' => trim($cols[2]),
            'load' => 'launchd',
            'active' => $running ? 'active' : 'inactive',
            'sub' => $running ? 'running' : 'stopped',
            'description' => 'launchd job (status ' . $status . ')',
            'scope' => $scope,
        ];
    }
    return $units;
}

/** Parse `launchctl list` output as read-only service information on macOS. */
function typephp_launchd_units(string $scope): array
{
    $bin = trim(typephp_shell_exec('command -v launchctl 2>/dev/null'));
    if ($bin === '') {
        return [];
    }
    $cmd = $scope === 'system' && !typephp_is_root() && typephp_has_sudo()
        ? 'sudo -n ' : '';
    $cmd .= escapeshellarg($bin) . ' list 2>/dev/null';
    $out = typephp_shell_exec(typephp_timeout_cmd('10s', $cmd));
    return typephp_parse_launchd_units($out, $scope);
}

/** Parse `systemctl list-units --type=service` output text for one scope. */
function typephp_parse_systemd_units(string $out, string $scope): array
{
    $units = [];
    foreach (explode("\n", $out) as $line) {
        $line = trim((string)preg_replace('/^●\s*/', '', trim((string)$line)));
        $fields = typephp_split_fields($line);
        if (count($fields) < 4 || preg_match('/\.service$/D', $fields[0]) !== 1) {
            continue;
        }
        $units[] = [
            'unit' => $fields[0],
            'load' => $fields[1],
            'active' => $fields[2],
            'sub' => $fields[3],
            'description' => typephp_fields_tail($fields, 4),
            'scope' => $scope,
        ];
    }
    return $units;
}

/** Parse `systemctl list-units --type=service` output for one scope. */
function typephp_systemd_units(string $scope): array
{
    if (typephp_is_macos()) {
        return typephp_launchd_units($scope);
    }
    $bin = trim(typephp_shell_exec('command -v systemctl 2>/dev/null'));
    if ($bin === '') {
        return [];
    }
    $cmd = typephp_timeout_cmd('10s', escapeshellarg($bin));
    if ($scope === 'user') {
        $cmd .= ' --user';
    }
    $cmd .= ' list-units --type=service --all --no-pager --no-legend 2>&1';
    $out = typephp_shell_exec($cmd);
    return typephp_parse_systemd_units($out, $scope);
}

/** Parse `Get-Service` tab-separated output as Windows service rows. */
function typephp_parse_windows_services(string $out, string $scope): array
{
    $units = [];
    foreach (explode("\n", $out) as $line) {
        $line = trim((string)$line);
        if ($line === '') {
            continue;
        }
        $cols = explode("\t", $line);
        if (count($cols) < 3 || $cols[0] === '') {
            continue;
        }
        $status = trim($cols[2]);
        $running = strcasecmp($status, 'Running') === 0;
        $units[] = [
            'unit' => trim($cols[0]),
            'load' => 'windows',
            'active' => $running ? 'active' : 'inactive',
            'sub' => $running ? 'running' : 'stopped',
            'description' => trim($cols[1]) . ' (' . $status . ')',
            'scope' => $scope,
        ];
    }
    return $units;
}

/** Assemble the service inventory result from raw command outputs.
 *  Shared by the synchronous command and the background async job. */
function typephp_build_systemd_result(string $systemOut, string $userOut, string $bin): array
{
    if (typephp_is_windows()) {
        $units = typephp_parse_windows_services($systemOut, 'system');
        $counts = ['total' => count($units), 'running' => 0, 'failed' => 0, 'user' => 0];
        foreach ($units as $unit) {
            if ($unit['sub'] === 'running') {
                $counts['running']++;
            }
        }
        return [
            'manager' => 'windows',
            'available' => true,
            'binary' => 'sc.exe',
            'can_admin' => typephp_is_root(),
            'counts' => $counts,
            'units' => $units,
            'user_units' => [],
        ];
    }
    if (typephp_is_macos()) {
        $units = typephp_parse_launchd_units($systemOut, 'system');
        $userUnits = typephp_parse_launchd_units($userOut, 'user');
    } else {
        $units = typephp_parse_systemd_units($systemOut, 'system');
        $userUnits = typephp_parse_systemd_units($userOut, 'user');
    }
    $counts = ['total' => count($units), 'running' => 0, 'failed' => 0, 'user' => count($userUnits)];
    foreach ($units as $unit) {
        if ($unit['sub'] === 'running') {
            $counts['running']++;
        }
        if ($unit['active'] === 'failed') {
            $counts['failed']++;
        }
    }
    return [
        'manager' => typephp_is_macos() ? 'launchd' : 'systemd',
        'available' => !typephp_is_macos() && $bin !== '',
        'binary' => $bin,
        'can_admin' => typephp_has_sudo(),
        'counts' => $counts,
        'units' => $units,
        'user_units' => $userUnits,
    ];
}

function typephp_cmd_systemd(array $payload): array
{
    $cached = typephp_cache_get('systemd', typephp_cache_force($payload) ? -1 : 10);
    if (count($cached) > 0) {
        return $cached;
    }
    if (typephp_is_windows()) {
        $out = (string)preg_replace('/\r/', '', typephp_ps_run(
            'Get-Service -ErrorAction SilentlyContinue | ForEach-Object { '
            . '$_.Name + [char]9 + $_.DisplayName + [char]9 + $_.Status }'
        ));
        $result = typephp_build_systemd_result($out, '', 'sc.exe');
        typephp_cache_set('systemd', $result);
        return $result;
    }
    $bin = trim(typephp_shell_exec(
        typephp_is_macos() ? 'command -v launchctl 2>/dev/null' : 'command -v systemctl 2>/dev/null'
    ));
    $systemOut = '';
    $userOut = '';
    $userError = '';
    if ($bin !== '') {
        if (typephp_is_macos()) {
            $systemOut = typephp_inventory_output(
                typephp_timeout_cmd('10s', escapeshellarg($bin) . ' list 2>/dev/null')
            );
            $userOut = $systemOut;
        } else {
            $systemOut = typephp_inventory_output(
                typephp_timeout_cmd('10s', escapeshellarg($bin) . ' list-units --type=service --all --no-pager --no-legend 2>&1')
            );
            typephp_job_checkpoint(55);
            try {
                $userOut = typephp_inventory_output(
                    typephp_timeout_cmd('10s', escapeshellarg($bin) . ' --user list-units --type=service --all --no-pager --no-legend 2>&1')
                );
            } catch (RuntimeException $e) {
                // A session without a user bus can still display system units.
                typephp_job_checkpoint();
                $userError = $e->getMessage();
            }
        }
    }
    $result = typephp_build_systemd_result($systemOut, $userOut, $bin);
    if ($userError !== '') {
        $result['user_error'] = $userError;
        return $result;
    }
    typephp_cache_set('systemd', $result);
    return $result;
}

/** Run one Windows service verb on a validated service name. */
function typephp_systemd_control_windows(string $unit, string $action): array
{
    if (!typephp_is_root()) {
        return ['ok' => false, 'error' => 'Windows 服务启停需要管理员权限（此处仅只读展示）'];
    }
    $verbs = [
        'start' => 'Start-Service',
        'stop' => 'Stop-Service',
        'restart' => 'Restart-Service',
        'enable' => 'Set-Service -StartupType Automatic',
        'disable' => 'Set-Service -StartupType Disabled',
    ];
    if (!isset($verbs[$action])) {
        return ['ok' => false, 'error' => 'unsupported service action'];
    }
    $ps = $verbs[$action] . ' -Name ' . typephp_ps_quote($unit) . ' -ErrorAction Continue';
    $out = trim((string)preg_replace('/\r/', '', typephp_ps_run($ps)));
    $ok = strpos(strtolower($out), 'error') === false
        && strpos(strtolower($out), 'denied') === false
        && strpos(strtolower($out), 'cannot') === false;
    if ($ok) {
        typephp_cache_clear_dynamic();
    }
    return ['ok' => $ok, 'action' => $action, 'unit' => $unit, 'scope' => 'system', 'output' => $out];
}

/** Run a systemctl verb on one validated service unit. */
function typephp_systemd_control(array $payload, string $action): array
{
    $unit = isset($payload['unit']) ? (string)$payload['unit'] : '';
    $scope = isset($payload['scope']) && $payload['scope'] === 'user' ? 'user' : 'system';
    if ($unit === '') {
        return ['ok' => false, 'error' => 'invalid service unit'];
    }
    if (typephp_is_windows()) {
        if (preg_match('/^[A-Za-z0-9_.-]+$/D', $unit) !== 1) {
            return ['ok' => false, 'error' => 'invalid Windows service name'];
        }
        return typephp_systemd_control_windows($unit, $action);
    }
    if (preg_match('/^[A-Za-z0-9_@.:-]+\.service$/D', $unit) !== 1) {
        return ['ok' => false, 'error' => 'invalid service unit'];
    }
    if (typephp_is_macos()) {
        return ['ok' => false, 'error' => 'macOS 使用 launchd；Systemd 服务启停仅适用于 Linux（此处仅只读展示）'];
    }
    $bin = trim(typephp_shell_exec('command -v systemctl 2>/dev/null'));
    if ($bin === '') {
        return ['ok' => false, 'error' => 'systemctl not found'];
    }
    $cmd = '';
    if ($scope === 'system' && !typephp_is_root()) {
        if (!typephp_has_sudo()) {
            return ['ok' => false, 'error' => '需要 root 权限：当前账户无法免密 sudo，请在终端运行 sudo systemctl ' . $action . ' ' . $unit];
        }
        $cmd = 'sudo -n ';
    }
    $cmd .= escapeshellarg($bin);
    if ($scope === 'user') {
        $cmd .= ' --user';
    }
    $cmd .= ' ' . $action . ' ' . escapeshellarg($unit) . ' 2>&1';
    $out = trim(typephp_shell_exec(typephp_timeout_cmd('25s', $cmd)));
    $lower = strtolower($out);
    $ok = strpos($lower, 'failed') === false
        && strpos($lower, 'denied') === false
        && strpos($lower, 'error') === false;
    if ($ok) {
        typephp_cache_clear_dynamic();
    }
    return [
        'ok' => $ok,
        'action' => $action,
        'unit' => $unit,
        'scope' => $scope,
        'output' => $out,
    ];
}
