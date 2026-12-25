<?php

/** Persistent JSON cache under ~/.typephp/flyenv-cache.
 *  TTL: -1 disables reading (force refresh), 0 means never expires. */
function typephp_cache_file(string $key): string
{
    $safe = preg_replace('/[^A-Za-z0-9_.:-]/', '_', $key);
    if (typephp_is_windows()) {
        $safe = str_replace(':', '_', $safe);
    }
    return typephp_home_dir() . '/.typephp/flyenv-cache/' . $safe . '.json';
}

/** Clear volatile caches after a state-changing operation.
 *  Static probes (language runtimes, OS/CPU, php-config details) stay warm. */
function typephp_cache_clear_dynamic(): void
{
    $dir = typephp_home_dir() . '/.typephp/flyenv-cache';
    $files = glob($dir . '/*.json');
    if (!is_array($files)) {
        return;
    }
    foreach ($files as $file) {
        $name = basename((string)$file);
        if ($name === 'languages.json' || $name === 'system_static.json'
            || strpos($name, 'php_detail_') === 0) {
            continue;
        }
        if (is_file($file)) {
            unlink($file);
        }
    }
}

function typephp_cache_get(string $key, int $ttl): array
{
    if ($ttl < 0) {
        return [];
    }
    $file = typephp_cache_file($key);
    if (!is_file($file)) {
        return [];
    }
    $cached = json_decode((string)file_get_contents($file), true);
    if (!is_array($cached) || !isset($cached['t']) || !isset($cached['data'])
        || !is_array($cached['data'])) {
        return [];
    }
    $age = time() - (int)$cached['t'];
    if ($age < 0 || ($ttl > 0 && $age > $ttl)) {
        return [];
    }
    return $cached['data'];
}

function typephp_cache_set(string $key, array $data): void
{
    $dir = typephp_home_dir() . '/.typephp/flyenv-cache';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    if (!is_dir($dir)) {
        return;
    }
    $file = typephp_cache_file($key);
    $tmp = $file . '.tmp';
    $payload = ['t' => time(), 'data' => typephp_json_clean($data)];
    if (file_put_contents($tmp, (string)json_encode($payload), LOCK_EX) !== false) {
        rename($tmp, $file);
    }
}

function typephp_cache_force(array $payload): bool
{
    return isset($payload['refresh']) && $payload['refresh'] === true;
}

/** Warm static caches in a detached child so the overview opens quickly. */
function typephp_preload_cache(): void
{
    if (count(typephp_cache_get('languages', 86400)) === 0) {
        typephp_cmd_languages();
    }
    if (count(typephp_cache_get('system_static', 3600)) === 0) {
        typephp_cmd_system_info();
    }
    if (count(typephp_cache_get('php_list', 300)) === 0) {
        typephp_cmd_php_list();
    }
    if (count(typephp_cache_get('nginx_status', 30)) === 0) {
        typephp_cmd_nginx_status([]);
    }
}

/** Locate the running AOT executable for detached warmup children. */
function typephp_self_exe(): string
{
    $arg0 = isset($_SERVER['argv'][0]) ? (string)$_SERVER['argv'][0] : '';
    if ($arg0 === '') {
        return '';
    }
    if (typephp_is_absolute_path($arg0) && is_file($arg0)) {
        return $arg0;
    }
    // AOT argv[0] is often relative to the working directory (./typephp_flyenv).
    $cwd = (string)getcwd();
    if ($cwd !== '') {
        $resolved = rtrim($cwd, '/\\') . '/' . $arg0;
        if (is_file($resolved)) {
            return $resolved;
        }
    }
    $name = basename($arg0);
    if (typephp_is_windows()) {
        $name = str_replace(['.exe', '.EXE'], '', $name);
    }
    if ($name !== '') {
        return typephp_cmd_available($name);
    }
    return '';
}

/** Start the detached static-cache warmup once; returns immediately. */
function typephp_warmup_start(): array
{
    if (count(typephp_cache_get('languages', 86400)) > 0
        && count(typephp_cache_get('system_static', 3600)) > 0
        && count(typephp_cache_get('php_list', 300)) > 0) {
        return ['ok' => true, 'cached' => true];
    }
    $exe = typephp_self_exe();
    if ($exe === '') {
        return ['ok' => false, 'error' => 'cannot locate executable'];
    }
    $marker = typephp_home_dir() . '/.typephp/flyenv-warmup.flag';
    if (is_file($marker)) {
        return ['ok' => true, 'started' => true];
    }
    $dir = typephp_home_dir() . '/.typephp';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    if (!is_dir($dir)) {
        return ['ok' => false, 'error' => 'cannot create state directory'];
    }
    file_put_contents($marker, (string)time(), LOCK_EX);
    if (typephp_is_windows()) {
        $script = '$env:TYPEPHP_FLYENV_WARMUP="1"; Start-Process -FilePath '
            . typephp_ps_quote($exe) . ' -WindowStyle Hidden';
    } else {
        $script = 'TYPEPHP_FLYENV_WARMUP=1 ' . escapeshellarg($exe) . ' >/dev/null 2>&1';
    }
    typephp_async_spawn($script);
    return ['ok' => true, 'started' => true];
}
