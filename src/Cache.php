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
            @unlink($file);
        }
    }
}

function typephp_cache_get(string $key, int $ttl): array
{
    if (typephp_is_selftest() && $ttl >= 0) {
        $fixture = typephp_selftest_cache($key);
        if (count($fixture) > 0) {
            return $fixture;
        }
    }
    if ($ttl < 0) {
        return [];
    }
    $file = typephp_cache_file($key);
    if (!is_file($file)) {
        return [];
    }
    $cached = json_decode((string)@file_get_contents($file), true);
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
    typephp_job_checkpoint();
    $payload = ['t' => time(), 'data' => typephp_json_clean($data)];
    typephp_write_json(typephp_cache_file($key), $payload);
}

/** Each writer owns its temporary file, including simultaneous threads in one PID. */
function typephp_write_json(string $file, array $data): bool
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return false;
    $encoded = (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === '') return false;
    $tmp = (string)@tempnam($dir, 'flyenv-');
    if ($tmp === '') return false;
    if (@file_put_contents($tmp, $encoded, LOCK_EX) === strlen($encoded) && @rename($tmp, $file)) {
        return true;
    }
    @unlink($tmp);
    return false;
}

function typephp_cache_force(array $payload): bool
{
    return isset($payload['refresh']) && $payload['refresh'] === true;
}

/* No detached process or persistent flag. Live jobs are owned by this window. */
function typephp_warmup_start(): array
{
    $job = typephp_async_job_start(['kind' => 'warmup']);
    $job['ok'] = $job['state'] !== 'failed';
    $job['started'] = $job['ok'];
    return $job;
}
