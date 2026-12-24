<?php

function typephp_db_last_colon(string $text): int
{
    $pos = -1;
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        if ($text[$i] === ':') {
            $pos = $i;
        }
    }
    return $pos;
}

function typephp_db_listening_ports(): array
{
    $ports = [];
    if (typephp_is_windows()) {
        $raw = (string)preg_replace('/\r/', '', typephp_ps_run(
            'Get-NetTCPConnection -State Listen -ErrorAction SilentlyContinue | '
            . 'Select-Object -ExpandProperty LocalPort'
        ));
        foreach (explode("\n", $raw) as $line) {
            $port = trim((string)$line);
            if (preg_match('/^[0-9]+$/D', $port) === 1) {
                $ports[$port] = true;
            }
        }
        return $ports;
    }
    if (typephp_is_macos()) {
        $out = (string)shell_exec(typephp_timeout_cmd('5s', 'lsof -nP -iTCP -sTCP:LISTEN 2>/dev/null'));
        foreach (explode("\n", $out) as $line) {
            if (preg_match('/:([0-9]+)\s+\(LISTEN\)/', $line, $m) === 1) {
                $ports[$m[1]] = true;
            }
        }
        return $ports;
    }
    $out = (string)shell_exec(typephp_timeout_cmd('5s', 'ss -ltn 2>/dev/null'));
    foreach (explode("\n", $out) as $line) {
        $fields = typephp_split_fields($line);
        if (count($fields) < 4) {
            continue;
        }
        $colon = typephp_db_last_colon($fields[3]);
        if ($colon < 0) {
            continue;
        }
        $port = substr($fields[3], $colon + 1);
        if (preg_match('/^[0-9]+$/D', $port) === 1) {
            $ports[$port] = true;
        }
    }
    return $ports;
}

function typephp_db_containers(): array
{
    $bin = typephp_cmd_available('docker');
    if ($bin === '') {
        return [];
    }
    $format = '{{.Names}}\t{{.Image}}\t{{.Ports}}';
    $out = (string)shell_exec(
        typephp_timeout_cmd('8s', escapeshellarg($bin) . ' ps --format ' . escapeshellarg($format) . ' 2>/dev/null')
    );
    $items = [];
    foreach (explode("\n", $out) as $line) {
        $cols = explode("\t", trim((string)$line));
        if (count($cols) < 2 || preg_match('/(mysql|maria|postgres|redis|mongo|clickhouse|sqlite)/i', $cols[1]) !== 1) {
            continue;
        }
        $items[] = [
            'name' => trim($cols[0]),
            'image' => trim($cols[1]),
            'ports' => isset($cols[2]) ? trim($cols[2]) : '',
        ];
    }
    return $items;
}

/** Catalog of database families; only detected clients or listening ports appear. */
function typephp_db_catalog(): array
{
    return [
        ['id' => 'mysql', 'label' => 'MySQL / MariaDB', 'bins' => 'mysql,mariadb',
            'port' => '3306', 'probe' => '%s -h 127.0.0.1 -P 3306 -e "SELECT VERSION();" 2>&1'],
        ['id' => 'postgres', 'label' => 'PostgreSQL', 'bins' => 'psql',
            'port' => '5432', 'probe' => '%s -h 127.0.0.1 -p 5432 -c "SELECT version();" 2>&1'],
        ['id' => 'redis', 'label' => 'Redis', 'bins' => 'redis-cli',
            'port' => '6379', 'probe' => '%s -h 127.0.0.1 -p 6379 PING 2>&1'],
        ['id' => 'mongo', 'label' => 'MongoDB', 'bins' => 'mongosh,mongo',
            'port' => '27017', 'probe' => '%s --quiet --host 127.0.0.1 --port 27017 --eval "db.version()" 2>&1'],
        ['id' => 'clickhouse', 'label' => 'ClickHouse', 'bins' => 'clickhouse-client',
            'port' => '9000', 'probe' => '%s --host 127.0.0.1 --query "SELECT version()" 2>&1'],
        ['id' => 'sqlite', 'label' => 'SQLite', 'bins' => 'sqlite3',
            'port' => '', 'probe' => '%s --version 2>&1'],
        ['id' => 'duckdb', 'label' => 'DuckDB', 'bins' => 'duckdb',
            'port' => '', 'probe' => '%s --version 2>&1'],
    ];
}

function typephp_cmd_databases(array $payload): array
{
    $cached = typephp_cache_get('databases', typephp_cache_force($payload) ? -1 : 30);
    if (count($cached) > 0) {
        return $cached;
    }
    $catalog = typephp_db_catalog();
    $names = [];
    foreach ($catalog as $entry) {
        foreach (explode(',', $entry['bins']) as $bin) {
            $names[] = $bin;
        }
    }
    $clients = typephp_probe_bin_map($names);
    $ports = typephp_db_listening_ports();
    $items = [];
    foreach ($catalog as $entry) {
        $chosen = '';
        foreach (explode(',', $entry['bins']) as $bin) {
            if (isset($clients[$bin])) {
                $chosen = $bin;
                break;
            }
        }
        $port = $entry['port'];
        $listening = $port !== '' && isset($ports[$port]);
        if ($chosen === '' && !$listening) {
            continue;
        }
        $status = 'client_only';
        $clientVersion = $chosen !== ''
            ? typephp_probe_version($clients[$chosen], '%s --version 2>&1')
            : '';
        $detail = $clientVersion;
        if ($listening && $chosen !== '') {
            $probe = str_replace('%s', escapeshellarg($clients[$chosen]), $entry['probe']);
            if (typephp_is_windows()) {
                $probe = typephp_win_cmd($probe);
            }
            $first = typephp_probe_first_line(typephp_timeout_cmd('3s', $probe));
            if (strpos(strtolower($first), 'denied') !== false
                || strpos(strtolower($first), 'noauth') !== false
                || strpos(strtolower($first), 'password') !== false
                || strpos(strtolower($first), 'auth') !== false) {
                $status = 'auth_required';
                $detail = $first;
            } else if ($first !== '') {
                $status = 'connected';
                $detail = $first;
            }
        } else if ($listening) {
            $status = 'port_only';
        }
        $items[] = [
            'id' => $entry['id'],
            'label' => $entry['label'],
            'client' => $chosen,
            'client_path' => $chosen !== '' ? $clients[$chosen] : '',
            'client_version' => $clientVersion,
            'port' => $port,
            'listening' => $listening,
            'status' => $status,
            'detail' => $detail,
        ];
    }
    $result = [
        'total' => count($items),
        'items' => $items,
        'containers' => typephp_db_containers(),
    ];
    typephp_cache_set('databases', $result);
    return $result;
}

/** Run one redis-cli command against loopback with a hard timeout. */
function typephp_db_redis_run(string $args, int $timeout): string
{
    $bin = typephp_cmd_available('redis-cli');
    if ($bin === '') {
        return 'redis-cli not found';
    }
    return trim((string)shell_exec(
        typephp_timeout_cmd((string)$timeout . 's', escapeshellarg($bin) . ' -h 127.0.0.1 -p 6379 ' . $args . ' 2>&1')
    ));
}

function typephp_db_redis_info(array $payload): array
{
    $cached = typephp_cache_get('db_redis_info', typephp_cache_force($payload) ? -1 : 5);
    if (count($cached) > 0) {
        return $cached;
    }
    $raw = typephp_db_redis_run('INFO', 5);
    $wanted = ',redis_version,redis_mode,connected_clients,used_memory_human,'
        . 'used_memory_peak_human,uptime_in_seconds,total_commands_processed,'
        . 'keyspace_hits,keyspace_misses,db0,db1,';
    $metrics = [];
    foreach (explode("\n", $raw) as $line) {
        $line = trim((string)$line);
        $colon = strpos($line, ':');
        if ($colon === false || $colon === 0) {
            continue;
        }
        $key = substr($line, 0, $colon);
        if (strpos($wanted, ',' . $key . ',') !== false) {
            $metrics[$key] = substr($line, $colon + 1);
        }
    }
    $result = ['ok' => count($metrics) > 0, 'metrics' => $metrics, 'raw' => $raw];
    if ($result['ok']) {
        typephp_cache_set('db_redis_info', $result);
    }
    return $result;
}

function typephp_db_redis_keys(array $payload): array
{
    $pattern = isset($payload['pattern']) ? (string)$payload['pattern'] : '*';
    if ($pattern === '' || strlen($pattern) > 64
        || preg_match('/^[A-Za-z0-9_*?:.\[\]@\/-]+$/D', $pattern) !== 1) {
        return ['ok' => false, 'error' => 'invalid key pattern', 'items' => []];
    }
    $cacheKey = 'db_redis_keys:' . $pattern;
    $cached = typephp_cache_get($cacheKey, typephp_cache_force($payload) ? -1 : 5);
    if (count($cached) > 0) {
        return $cached;
    }
    $raw = typephp_db_redis_run('KEYS ' . escapeshellarg($pattern), 5);
    $items = [];
    foreach (explode("\n", $raw) as $line) {
        $key = trim((string)$line);
        if ($key !== '') {
            $items[] = $key;
        }
        if (count($items) >= 100) {
            break;
        }
    }
    $dbsize = typephp_db_redis_run('DBSIZE', 3);
    $result = [
        'ok' => strpos(strtolower($raw), 'error') === false,
        'pattern' => $pattern,
        'dbsize' => $dbsize,
        'items' => $items,
    ];
    if ($result['ok']) {
        typephp_cache_set($cacheKey, $result);
    }
    return $result;
}

function typephp_db_redis_get(array $payload): array
{
    $key = isset($payload['key']) ? (string)$payload['key'] : '';
    if ($key === '' || strlen($key) > 256 || preg_match('/^[A-Za-z0-9_.:@\/-]+$/D', $key) !== 1) {
        return ['ok' => false, 'error' => 'invalid redis key'];
    }
    $raw = typephp_db_redis_run('GET ' . escapeshellarg($key), 5);
    if (strlen($raw) > 4000) {
        $raw = substr($raw, 0, 4000) . '... (truncated)';
    }
    return ['ok' => true, 'key' => $key, 'value' => $raw];
}

function typephp_db_redis_flush(array $payload): array
{
    $raw = typephp_db_redis_run('FLUSHDB', 10);
    $ok = strpos(strtolower($raw), 'error') === false && strpos(strtolower($raw), 'noauth') === false;
    if ($ok) {
        typephp_cache_clear_dynamic();
    }
    return ['ok' => $ok, 'action' => 'flushdb', 'output' => $raw];
}

/** Inspect a local SQLite file's tables and schema without modifying it. */
function typephp_db_sqlite_inspect(array $payload): array
{
    $path = isset($payload['path']) ? (string)$payload['path'] : '';
    if (!typephp_is_absolute_path($path)
        || preg_match('/\.(db|sqlite|sqlite3)$/D', $path) !== 1
        || !is_file($path)) {
        return ['ok' => false, 'error' => 'invalid or missing SQLite file'];
    }
    $bin = typephp_cmd_available('sqlite3');
    if ($bin === '') {
        return ['ok' => false, 'error' => 'sqlite3 not found'];
    }
    $cacheKey = 'db_sqlite:' . $path;
    $cached = typephp_cache_get($cacheKey, typephp_cache_force($payload) ? -1 : 30);
    if (count($cached) > 0) {
        return $cached;
    }
    $q = escapeshellarg($bin) . ' ' . escapeshellarg($path);
    $tables = trim((string)shell_exec(typephp_timeout_cmd('5s', $q . ' ".tables" 2>&1')));
    $schema = trim((string)shell_exec(typephp_timeout_cmd('5s', $q . ' ".schema" 2>&1')));
    if (strlen($schema) > 20000) {
        $schema = substr($schema, 0, 20000) . '... (truncated)';
    }
    $result = [
        'ok' => strpos(strtolower($tables . $schema), 'error') === false,
        'path' => $path,
        'tables' => $tables === '' ? [] : typephp_split_fields($tables),
        'schema' => $schema,
    ];
    if ($result['ok']) {
        typephp_cache_set($cacheKey, $result);
    }
    return $result;
}
