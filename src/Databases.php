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
        $out = typephp_shell_exec(typephp_timeout_cmd('5s', 'lsof -nP -iTCP -sTCP:LISTEN 2>/dev/null'));
        foreach (explode("\n", $out) as $line) {
            if (preg_match('/:([0-9]+)\s+\(LISTEN\)/', $line, $m) === 1) {
                $ports[$m[1]] = true;
            }
        }
        return $ports;
    }
    $out = typephp_shell_exec(typephp_timeout_cmd('5s', 'ss -ltn 2>/dev/null'));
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

/** Map published host ports of running Docker containers to container names.
 *  Used only to label database instances as host- vs container-deployed. */
function typephp_db_container_ports(): array
{
    $bin = typephp_cmd_available('docker');
    if ($bin === '') {
        return [];
    }
    $format = '{{.Names}}\t{{.Ports}}';
    $out = typephp_shell_exec(
        typephp_timeout_cmd('8s', escapeshellarg($bin) . ' ps --format ' . escapeshellarg($format) . ' 2>/dev/null')
    );
    $ports = [];
    foreach (explode("\n", $out) as $line) {
        $cols = explode("\t", trim((string)$line));
        if (count($cols) < 2 || trim($cols[0]) === '') {
            continue;
        }
        $name = trim($cols[0]);
        // Ports look like "0.0.0.0:3306->3306/tcp, :::3306->3306/tcp, 33060/tcp".
        if (preg_match_all('/([0-9]+)->[0-9]+\/tcp/', $cols[1], $matches) > 0) {
            foreach ($matches[1] as $port) {
                $ports[$port] = $name;
            }
        }
    }
    return $ports;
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
    $containerPorts = typephp_db_container_ports();
    foreach ($containerPorts as $mappedPort => $containerName) {
        $ports[$mappedPort] = true;
    }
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
        $containerName = $port !== '' && isset($containerPorts[$port])
            ? (string)$containerPorts[$port] : '';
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
            'deployment' => $containerName !== '' ? 'container' : 'host',
            'container_name' => $containerName,
        ];
    }
    $result = [
        'total' => count($items),
        'items' => $items,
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
    return trim(typephp_shell_exec(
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
    $tables = trim(typephp_shell_exec(typephp_timeout_cmd('5s', $q . ' ".tables" 2>&1')));
    $schema = trim(typephp_shell_exec(typephp_timeout_cmd('5s', $q . ' ".schema" 2>&1')));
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

/** Validate loopback SQL connection parameters; credentials are never cached. */
function typephp_db_sql_target(array $payload, string $engine): array
{
    $bin = typephp_cmd_available($engine === 'mysql' ? 'mysql' : 'psql');
    if ($bin === '') {
        return ['ok' => false, 'error' => ($engine === 'mysql' ? 'mysql' : 'psql') . ' client not found'];
    }
    $host = isset($payload['host']) ? trim((string)$payload['host']) : '127.0.0.1';
    if ($host !== '127.0.0.1' && $host !== 'localhost' && $host !== '::1') {
        return ['ok' => false, 'error' => 'only loopback database connections are allowed'];
    }
    $defaultPort = $engine === 'mysql' ? 3306 : 5432;
    $port = isset($payload['port']) && (string)$payload['port'] !== ''
        ? (int)$payload['port'] : $defaultPort;
    if ($port < 1 || $port > 65535) {
        return ['ok' => false, 'error' => 'invalid port'];
    }
    $user = isset($payload['user']) ? trim((string)$payload['user']) : '';
    if ($user !== '' && preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $user) !== 1) {
        return ['ok' => false, 'error' => 'invalid user name'];
    }
    $database = isset($payload['database']) ? trim((string)$payload['database']) : '';
    if ($database !== '' && preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $database) !== 1) {
        return ['ok' => false, 'error' => 'invalid database name'];
    }
    $password = isset($payload['password']) ? (string)$payload['password'] : '';
    if (strlen($password) > 128 || preg_match('/[\r\n\0]/', $password) === 1) {
        return ['ok' => false, 'error' => 'invalid password'];
    }
    if (typephp_is_windows() && preg_match('/[%\"^!]/', $password) === 1) {
        return ['ok' => false, 'error' => 'password contains unsupported Windows shell characters'];
    }
    return [
        'ok' => true,
        'bin' => $bin,
        'host' => $host,
        'port' => $port,
        'user' => $user,
        'database' => $database,
        'password' => $password,
    ];
}

/** Only a single read-only statement is accepted. */
function typephp_db_sql_is_readonly(string $sql): bool
{
    $sql = trim($sql);
    if ($sql === '' || strlen($sql) > 4000 || strpos($sql, ';') !== false) {
        return false;
    }
    if (preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN)\s/i', $sql) !== 1) {
        return false;
    }
    return preg_match('/\b(INTO\s+OUTFILE|INTO\s+DUMPFILE|LOAD_FILE|COPY\s+\w+\s+TO)\b/i', $sql) !== 1;
}

/** Execute one read-only SQL statement via the local CLI using a temp SQL file. */
function typephp_db_sql_exec(array $target, string $sql, bool $withHeader = false): array
{
    $sqlFile = (string)tempnam(sys_get_temp_dir(), 'flyenv-sql-');
    if ($sqlFile === '' || file_put_contents($sqlFile, $sql, LOCK_EX) !== strlen($sql)) {
        if ($sqlFile !== '') @unlink($sqlFile);
        return ['ok' => false, 'error' => 'cannot write temporary SQL file'];
    }
    $engine = $target['engine'];
    $args = escapeshellarg($target['bin'])
        . ' -h ' . escapeshellarg($target['host'])
        . ($engine === 'mysql' ? ' -P ' : ' -p ') . escapeshellarg((string)$target['port']);
    if ($target['user'] !== '') {
        $args .= ($engine === 'mysql' ? ' -u ' : ' -U ') . escapeshellarg($target['user']);
    }
    if ($target['database'] !== '') {
        $args .= ($engine === 'mysql' ? ' --database=' : ' -d ')
            . escapeshellarg($target['database']);
    }
    if ($engine === 'mysql') {
        $args .= ' --batch' . ($withHeader ? '' : ' --skip-column-names')
            . ' < ' . escapeshellarg($sqlFile) . ' 2>&1';
        $env = 'MYSQL_PWD';
    } else {
        $args .= ' -X -A -t -f ' . escapeshellarg($sqlFile) . ' 2>&1';
        $env = 'PGPASSWORD';
    }
    if (typephp_is_windows()) {
        $cmd = typephp_timeout_cmd('10s',
            'set "' . $env . '=' . $target['password'] . '" && ' . $args);
    } else {
        // GNU timeout execs its command directly, so a shell assignment such as
        // MYSQL_PWD=root would be treated as an executable name. Use env inside
        // the timeout command so the password reaches mysql/psql as a variable.
        $cmd = typephp_timeout_cmd('10s',
            'env ' . escapeshellarg($env . '=' . $target['password']) . ' ' . $args);
    }
    try {
        $raw = typephp_shell_exec($cmd);
    } finally {
        @unlink($sqlFile);
    }
    $out = $withHeader ? $raw : trim($raw);
    $maxChars = $withHeader ? 120000 : 20000;
    $maxLines = $withHeader ? 250 : 200;
    if (strlen($out) > $maxChars) {
        $out = substr($out, 0, $maxChars) . '... (truncated)';
    }
    $lines = explode("\n", $out);
    if (count($lines) > $maxLines) {
        $out = implode("\n", array_slice($lines, 0, $maxLines)) . '... (truncated)';
    }
    $failed = preg_match('/^\s*(ERROR|FATAL|psql:|mysql:)/im', $out) === 1;
    return ['ok' => !$failed, 'engine' => $engine, 'output' => $out];
}

/** Dispatch table/schema/read-only query commands for MySQL and PostgreSQL. */
function typephp_cmd_db_sql(array $payload, string $action): array
{
    $engine = isset($payload['engine']) ? (string)$payload['engine'] : '';
    if ($engine !== 'mysql' && $engine !== 'postgres') {
        return ['ok' => false, 'error' => 'unsupported database engine'];
    }
    $target = typephp_db_sql_target($payload, $engine);
    if (!$target['ok']) {
        return $target;
    }
    $target['engine'] = $engine;
    if ($action === 'db_sql_query') {
        $sql = isset($payload['sql']) ? (string)$payload['sql'] : '';
        if (!typephp_db_sql_is_readonly($sql)) {
            return ['ok' => false, 'error' => 'only a single read-only SELECT/SHOW/DESCRIBE/EXPLAIN statement is allowed'];
        }
        return typephp_db_sql_exec($target, $sql);
    }
    if ($action === 'db_sql_tables') {
        $sql = $engine === 'mysql'
            ? 'SHOW TABLES'
            : "SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename";
        return typephp_db_sql_exec($target, $sql);
    }
    $table = isset($payload['table']) ? (string)$payload['table'] : '';
    if ($table === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_.]{0,63}$/D', $table) !== 1) {
        return ['ok' => false, 'error' => 'invalid table name'];
    }
    $sql = $engine === 'mysql'
        ? 'SHOW CREATE TABLE `' . $table . '`'
        : "SELECT column_name, data_type, is_nullable FROM information_schema.columns WHERE table_name = '"
            . $table . "' ORDER BY ordinal_position";
    return typephp_db_sql_exec($target, $sql);
}

/** Credentials are persisted only in the current user's home with 0600 permissions. */
function typephp_db_credentials_path(): string
{
    return typephp_home_dir() . '/.typephp/flyenv-db-credentials.json';
}

function typephp_db_credentials_load(): array
{
    $file = typephp_db_credentials_path();
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string)file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function typephp_db_credentials_save(array $payload): array
{
    $engine = isset($payload['engine']) ? (string)$payload['engine'] : 'mysql';
    if ($engine !== 'mysql' && $engine !== 'postgres') {
        return ['ok' => false, 'error' => 'unsupported database engine'];
    }
    $target = typephp_db_sql_target($payload, $engine);
    if (!$target['ok']) {
        return $target;
    }
    $all = typephp_db_credentials_load();
    $all[$engine] = [
        'host' => $target['host'],
        'port' => $target['port'],
        'user' => $target['user'],
        'password' => $target['password'],
        'database' => $target['database'],
    ];
    $file = typephp_db_credentials_path();
    if (!typephp_write_json($file, $all)) {
        return ['ok' => false, 'error' => 'cannot save credentials'];
    }
    @chmod($file, 0600);
    return [
        'ok' => true,
        'saved' => true,
        'engine' => $engine,
        'host' => $target['host'],
        'port' => $target['port'],
        'user' => $target['user'],
        'database' => $target['database'],
    ];
}

function typephp_db_credentials_get(array $payload): array
{
    $engine = isset($payload['engine']) ? (string)$payload['engine'] : 'mysql';
    $all = typephp_db_credentials_load();
    $saved = isset($all[$engine]) && is_array($all[$engine]) ? $all[$engine] : [];
    return [
        'ok' => true,
        'engine' => $engine,
        'credentials' => [
            'host' => isset($saved['host']) ? (string)$saved['host'] : '',
            'port' => isset($saved['port']) ? (string)$saved['port'] : '',
            'user' => isset($saved['user']) ? (string)$saved['user'] : '',
            'password' => isset($saved['password']) ? (string)$saved['password'] : '',
            'database' => isset($saved['database']) ? (string)$saved['database'] : '',
        ],
    ];
}

/** Saved credentials fill in fields omitted from an explicit IPC payload. */
function typephp_db_sql_saved_target(array $payload, string $engine): array
{
    $all = typephp_db_credentials_load();
    $saved = isset($all[$engine]) && is_array($all[$engine]) ? $all[$engine] : [];
    foreach (['host', 'port', 'user', 'password', 'database'] as $key) {
        if (!array_key_exists($key, $payload) && isset($saved[$key])) {
            $payload[$key] = $saved[$key];
        }
    }
    return typephp_db_sql_target($payload, $engine);
}

function typephp_db_sql_lines(string $output): array
{
    $items = [];
    foreach (explode("\n", trim($output)) as $line) {
        $name = trim($line);
        if ($name !== '' && strlen($name) <= 64
            && preg_match('/^[A-Za-z_][A-Za-z0-9_.$-]*$/D', $name) === 1) {
            $items[] = $name;
        }
    }
    return $items;
}

/** Run one read-only SELECT and parse mysql's tab-separated header and rows. */
function typephp_db_sql_rows(array $target, string $sql, int $rowLimit = 50): array
{
    $res = typephp_db_sql_exec($target, $sql, true);
    if (!$res['ok']) {
        return $res;
    }
    $lines = explode("\n", str_replace("\r\n", "\n", (string)$res['output']));
    // Drop just the record terminator. A blank line can be a one-column row.
    if ($lines[count($lines) - 1] === '') array_pop($lines);
    $header = count($lines) > 0 ? (string)$lines[0] : '';
    $columns = $header !== '' ? explode("\t", $header) : [];
    $rows = [];
    for ($i = 1; $i < count($lines); $i++) {
        $rows[] = explode("\t", (string)$lines[$i]);
        if (count($rows) >= $rowLimit) {
            break;
        }
    }
    return [
        'ok' => true,
        'columns' => $columns,
        'rows' => $rows,
        'row_count' => count($rows),
    ];
}

function typephp_db_mysql_quote_table(string $table): string
{
    return '`' . str_replace('`', '``', $table) . '`';
}

/** Connect, list databases, auto-load all tables and the first table's rows. */
function typephp_db_mysql_connect(array $payload): array
{
    $target = typephp_db_sql_saved_target($payload, 'mysql');
    if (!$target['ok']) {
        return $target;
    }
    $target['engine'] = 'mysql';
    $version = typephp_db_sql_exec($target, 'SELECT VERSION()');
    if (!$version['ok']) {
        return ['ok' => false, 'error' => trim((string)$version['output']) !== ''
            ? trim((string)$version['output']) : 'mysql connection failed'];
    }
    $dbRes = typephp_db_sql_exec($target, 'SHOW DATABASES');
    if (!$dbRes['ok']) {
        return $dbRes;
    }
    $databases = typephp_db_sql_lines((string)$dbRes['output']);
    $database = $target['database'];
    if ($database === '' && count($databases) > 0) {
        $system = ['information_schema', 'mysql', 'performance_schema', 'sys'];
        foreach ($databases as $candidate) {
            if (!in_array($candidate, $system, true)) {
                $database = $candidate;
                break;
            }
        }
        if ($database === '') {
            $database = $databases[0];
        }
    }
    $result = [
        'ok' => true,
        'version' => trim((string)$version['output']),
        'databases' => $databases,
        'database' => $database,
        'tables' => [],
        'table' => '',
        'columns' => [],
        'rows' => [],
        'row_count' => 0,
        'page' => 1,
        'page_size' => 50,
        'total' => 0,
        'total_pages' => 1,
        'count_ok' => false,
    ];
    if ($database === '') {
        return $result;
    }
    $target['database'] = $database;
    $tables = typephp_db_mysql_tables($target);
    if (!$tables['ok']) {
        return $tables;
    }
    $result['tables'] = $tables['tables'];
    if (count($result['tables']) > 0) {
        $result['table'] = $result['tables'][0];
        $target['table'] = $result['table'];
        $rows = typephp_db_mysql_rows($target);
        if ($rows['ok']) {
            $result['columns'] = $rows['columns'];
            $result['rows'] = $rows['rows'];
            $result['row_count'] = $rows['row_count'];
            $result['page'] = $rows['page'];
            $result['page_size'] = $rows['page_size'];
            $result['total'] = $rows['total'];
            $result['total_pages'] = $rows['total_pages'];
            $result['count_ok'] = $rows['count_ok'];
        } else {
            $result['error'] = $rows['error'] ?? 'cannot read table rows';
        }
    }
    return $result;
}

function typephp_db_mysql_tables(array $payload): array
{
    $target = typephp_db_sql_saved_target($payload, 'mysql');
    if (!$target['ok']) {
        return $target;
    }
    $target['engine'] = 'mysql';
    $res = typephp_db_sql_exec($target, 'SHOW TABLES');
    if (!$res['ok']) {
        return $res;
    }
    return [
        'ok' => true,
        'database' => $target['database'],
        'tables' => typephp_db_sql_lines((string)$res['output']),
    ];
}

function typephp_db_mysql_count(array $target, string $table): array
{
    $sql = 'SELECT COUNT(*) FROM ' . typephp_db_mysql_quote_table($table);
    $res = typephp_db_sql_exec($target, $sql);
    if (!$res['ok']) {
        return ['ok' => false, 'total' => 0];
    }
    $line = trim((string)$res['output']);
    if (preg_match('/^([0-9]+)$/D', $line, $m) !== 1) {
        return ['ok' => false, 'total' => 0];
    }
    return ['ok' => true, 'total' => (int)$m[1]];
}

function typephp_db_mysql_rows(array $payload): array
{
    $target = typephp_db_sql_saved_target($payload, 'mysql');
    if (!$target['ok']) {
        return $target;
    }
    $target['engine'] = 'mysql';
    $table = isset($payload['table']) ? trim((string)$payload['table']) : '';
    if ($table === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_.$-]{0,63}$/D', $table) !== 1) {
        return ['ok' => false, 'error' => 'invalid table name'];
    }
    $pageSize = isset($payload['page_size']) ? (int)$payload['page_size'] : 50;
    if ($pageSize < 1) {
        $pageSize = 50;
    }
    if ($pageSize > 200) {
        $pageSize = 200;
    }
    $page = isset($payload['page']) ? (int)$payload['page'] : 1;
    if ($page < 1) {
        $page = 1;
    }
    $count = typephp_db_mysql_count($target, $table);
    $total = $count['ok'] ? $count['total'] : 0;
    $totalPages = $total > 0 ? (int)ceil($total / $pageSize) : 1;
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $pageSize;
    $sql = 'SELECT * FROM ' . typephp_db_mysql_quote_table($table)
        . ' LIMIT ' . $pageSize . ' OFFSET ' . $offset;
    $res = typephp_db_sql_rows($target, $sql, $pageSize);
    if (!$res['ok']) {
        return $res;
    }
    $res['database'] = $target['database'];
    $res['table'] = $table;
    $res['page'] = $page;
    $res['page_size'] = $pageSize;
    $res['total'] = $total;
    $res['total_pages'] = $totalPages;
    $res['count_ok'] = $count['ok'];
    return $res;
}
