<?php

/** Parse `launchctl list` output as read-only service information on macOS. */
function typephp_launchd_units(string $scope): array
{
    $bin = trim((string)shell_exec('command -v launchctl 2>/dev/null'));
    if ($bin === '') {
        return [];
    }
    $cmd = $scope === 'system' && !typephp_is_root() && typephp_has_sudo()
        ? 'sudo -n ' : '';
    $cmd .= escapeshellarg($bin) . ' list 2>/dev/null';
    $out = (string)shell_exec(typephp_timeout_cmd('10s') . $cmd);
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

/** Parse `systemctl list-units --type=service` output for one scope. */
function typephp_systemd_units(string $scope): array
{
    if (typephp_is_macos()) {
        return typephp_launchd_units($scope);
    }
    $bin = trim((string)shell_exec('command -v systemctl 2>/dev/null'));
    if ($bin === '') {
        return [];
    }
    $cmd = typephp_timeout_cmd('10s') . escapeshellarg($bin);
    if ($scope === 'user') {
        $cmd .= ' --user';
    }
    $cmd .= ' list-units --type=service --all --no-pager --no-legend 2>&1';
    $out = (string)shell_exec($cmd);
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

function typephp_cmd_systemd(array $payload): array
{
    $cached = typephp_cache_get('systemd', typephp_cache_force($payload) ? -1 : 10);
    if (count($cached) > 0) {
        return $cached;
    }
    $bin = trim((string)shell_exec(
        typephp_is_macos() ? 'command -v launchctl 2>/dev/null' : 'command -v systemctl 2>/dev/null'
    ));
    $units = typephp_systemd_units('system');
    $userUnits = typephp_systemd_units('user');
    $counts = ['total' => count($units), 'running' => 0, 'failed' => 0, 'user' => count($userUnits)];
    foreach ($units as $unit) {
        if ($unit['sub'] === 'running') {
            $counts['running']++;
        }
        if ($unit['active'] === 'failed') {
            $counts['failed']++;
        }
    }
    $result = [
        'manager' => typephp_is_macos() ? 'launchd' : 'systemd',
        'available' => !typephp_is_macos() && $bin !== '',
        'binary' => $bin,
        'can_admin' => typephp_has_sudo(),
        'counts' => $counts,
        'units' => $units,
        'user_units' => $userUnits,
    ];
    typephp_cache_set('systemd', $result);
    return $result;
}

/** Run a systemctl verb on one validated service unit. */
function typephp_systemd_control(array $payload, string $action): array
{
    $unit = isset($payload['unit']) ? (string)$payload['unit'] : '';
    $scope = isset($payload['scope']) && $payload['scope'] === 'user' ? 'user' : 'system';
    if ($unit === '' || preg_match('/^[A-Za-z0-9_@.:-]+\.service$/D', $unit) !== 1) {
        return ['ok' => false, 'error' => 'invalid service unit'];
    }
    if (typephp_is_macos()) {
        return ['ok' => false, 'error' => 'macOS 使用 launchd；Systemd 服务启停仅适用于 Linux（此处仅只读展示）'];
    }
    $bin = trim((string)shell_exec('command -v systemctl 2>/dev/null'));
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
    $out = trim((string)shell_exec(typephp_timeout_cmd('25s') . $cmd));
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
