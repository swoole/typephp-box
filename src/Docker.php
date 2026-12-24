<?php

/** Read Docker container and image inventory via the local CLI. */
function typephp_cmd_docker(array $payload): array
{
    $cached = typephp_cache_get('docker', typephp_cache_force($payload) ? -1 : 10);
    if (count($cached) > 0) {
        return $cached;
    }
    $bin = trim((string)shell_exec('command -v docker 2>/dev/null'));
    $result = [
        'available' => $bin !== '',
        'binary' => $bin,
        'version' => '',
        'socket' => '/var/run/docker.sock',
        'containers' => [],
        'images' => [],
        'error' => '',
    ];
    if ($bin === '') {
        typephp_cache_set('docker', $result);
        return $result;
    }
    $version = trim((string)shell_exec(
        'timeout 5s ' . escapeshellarg($bin) . ' version --format ' . escapeshellarg('{{.Server.Version}}') . ' 2>&1'
    ));
    $result['version'] = $version;
    if (strpos(strtolower($version), 'permission denied') !== false) {
        $result['error'] = 'docker daemon access denied (check docker group membership)';
    }
    $psFormat = '{{.ID}}\t{{.Names}}\t{{.Image}}\t{{.Status}}\t{{.State}}\t{{.Ports}}';
    $ps = (string)shell_exec(
        'timeout 10s ' . escapeshellarg($bin) . ' ps -a --format ' . escapeshellarg($psFormat) . ' 2>&1'
    );
    foreach (explode("\n", $ps) as $line) {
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
    $imagesFormat = '{{.Repository}}\t{{.Tag}}\t{{.ID}}\t{{.Size}}';
    $images = (string)shell_exec(
        'timeout 10s ' . escapeshellarg($bin) . ' images --format ' . escapeshellarg($imagesFormat) . ' 2>&1'
    );
    foreach (explode("\n", $images) as $line) {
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
    typephp_cache_set('docker', $result);
    return $result;
}

/** Start, stop or restart one container; target is strictly validated. */
function typephp_docker_control(array $payload, string $action): array
{
    $target = isset($payload['target']) ? (string)$payload['target'] : '';
    if ($target === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', $target) !== 1) {
        return ['ok' => false, 'error' => 'invalid container name or id'];
    }
    $bin = trim((string)shell_exec('command -v docker 2>/dev/null'));
    if ($bin === '') {
        return ['ok' => false, 'error' => 'docker not installed'];
    }
    $out = trim((string)shell_exec(
        'timeout 30s ' . escapeshellarg($bin) . ' ' . $action . ' ' . escapeshellarg($target) . ' 2>&1'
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
