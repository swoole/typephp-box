<?php

function typephp_is_selftest(): bool
{
    return getenv('TYPEPHP_IPC_SELFTEST') !== false || getenv('TYPEPHP_WEBVIEW_SELFTEST') !== false;
}

/** External inventories are deterministic inputs. Never probe the user's services. */
function typephp_selftest_cache(string $key): array
{
    $fixtures = [
        'overview' => ['version' => 'fixture'],
        'nginx_status' => ['running' => false],
        'languages' => ['items' => []],
        'docker' => ['containers' => []],
        'systemd' => ['units' => []],
        'apt' => ['packages' => []],
        'databases' => ['items' => []],
        'db_redis_info' => ['ok' => true, 'metrics' => []],
        'db_redis_keys:*' => ['ok' => true, 'items' => []],
        'sudo_available' => ['ok' => false],
    ];
    return $fixtures[$key] ?? [];
}

/* Exercise real parsers on worker threads without probing the host. */
function typephp_selftest_job(string $kind, array $args): array
{
    if ($kind === 'package_inventory') return typephp_build_apt_result('', '', 'fixture');
    if ($kind === 'service_inventory') return typephp_build_systemd_result('', '', 'fixture');
    if ($kind === 'docker_inventory') return typephp_parse_docker_inventory('1.0', '', '', 'fixture');
    if ($kind === 'nginx_status') {
        $writer = (string)$args['writer'];
        for ($i = 0; $i < 12; $i++) {
            typephp_cache_set('shared-test', ['writer' => $writer, 'data' => str_repeat($writer, 4096)]);
            $record = typephp_cache_get('shared-test', 60);
            if (!isset($record['writer']) || $record['data'] !== str_repeat($record['writer'], 4096)) {
                throw new RuntimeException('incomplete cache record');
            }
        }
        return ['writer' => $writer];
    }
    if ($kind === 'logs') throw new RuntimeException('fixture failure');
    if ($kind === 'runtimes') {
        for ($i = 0; $i < 500; $i++) {
            typephp_job_checkpoint(25);
            usleep(10000);
        }
        return ['late' => true];
    }
    throw new RuntimeException('unexpected selftest job');
}

/** A transport rejection, a business rejection and a success are disjoint. */
function typephp_selftest_matches(array $data, int $id, string $reject, string $error, string $field): bool
{
    if (($data['id'] ?? 0) !== $id || !isset($data['ok'])) {
        return false;
    }
    if ($reject !== '') {
        return $data['ok'] === false && ($data['error'] ?? '') === $reject;
    }
    if ($data['ok'] !== true || !isset($data['result']) || !is_array($data['result'])) {
        return false;
    }
    $result = $data['result'];
    if ($error !== '') {
        return isset($result['ok']) && $result['ok'] === false && ($result['error'] ?? '') === $error;
    }
    return (!array_key_exists('ok', $result) || $result['ok'] === true)
        && ($result['error'] ?? '') === '' && ($result['state'] ?? '') !== 'failed'
        && ($field === '' || isset($result[$field]));
}

function typephp_selftest_wait(array $job, string $kind, string &$detail): bool
{
    $id = (string)($job['job_id'] ?? '');
    if (($job['kind'] ?? '') !== $kind || !typephp_async_job_valid_id($id) || ($job['state'] ?? '') !== 'running') {
        return false;
    }
    $request = (string)json_encode(['id' => 90, 'cmd' => 'async_job_status', 'payload' => ['job_id' => $id]]);
    for ($i = 0; $i < 100; $i++) {
        $detail = typephp_dispatch($request);
        $response = json_decode($detail, true);
        if (!is_array($response) || !typephp_selftest_matches($response, 90, '', '', 'state')) {
            return false;
        }
        $status = $response['result'];
        if (($status['job_id'] ?? '') !== $id || ($status['kind'] ?? '') !== $kind) {
            return false;
        }
        if ($status['state'] === 'done') {
            $result = $status['result'] ?? [];
            $key = $kind === 'docker_inventory' ? 'containers' : ($kind === 'service_inventory' ? 'units' : 'packages');
            return is_array($result) && isset($result[$key]) && is_array($result[$key])
                && (!array_key_exists('ok', $result) || $result['ok'] === true)
                && ($result['error'] ?? '') === '';
        }
        if ($status['state'] !== 'running') {
            return false;
        }
        usleep(20000);
    }
    $detail = 'async job timeout, last response=' . $detail;
    return false;
}

function typephp_ipc_selftest(): bool
{
    if (!typephp_is_selftest() || typephp_home_dir() === '') {
        return false;
    }
    $home = typephp_home_dir();
    $ini = $home . '/php.ini';
    $conf = $home . '/etc/php-fpm.conf';
    $requests = [
        1 => ['app_info', []],
        2 => ['php_list', []],
        3 => ['extension_list', []],
        4 => ['php_detail', []],
        5 => ['phpini_get', []],
        6 => ['phpini_set', ['path' => $home, 'file' => $ini, 'line' => 1, 'revision' => typephp_config_revision($ini), 'key' => 'memory_limit', 'value' => '256M']],
        9 => ['fpm_status', []],
        10 => ['nginx_status', []],
        11 => ['runtimes', []],
        12 => ['fpm_config_set', ['path' => $home, 'file' => $conf, 'line' => 1, 'revision' => typephp_config_revision($conf), 'key' => 'pm.max_children', 'value' => '5']],
        13 => ['extension_detail', ['name' => 'swoole_loader']],
        14 => ['fpm_start', []],
        15 => ['logs', []],
        16 => ['logs', ['category' => 'nginx']],
        17 => ['docker', []],
        18 => ['systemd', []],
        19 => ['apt', []],
        20 => ['docker_start', []],
        21 => ['service_start', []],
        22 => ['apt_install', []],
        23 => ['apt_search', ['q' => '']],
        24 => ['docker_logs', []],
        25 => ['docker_image_remove', []],
        26 => ['databases', []],
        27 => ['db_redis_info', []],
        28 => ['db_redis_keys', ['pattern' => '*']],
        29 => ['db_redis_get', []],
        30 => ['db_sqlite_inspect', ['path' => $home . '/missing.db']],
        31 => ['async_job_start', ['kind' => 'package_inventory', 'refresh' => true]],
        32 => ['async_job_start', ['kind' => 'service_inventory', 'refresh' => true]],
        33 => ['tray_set', ['menu' => [['id' => 'show', 'label' => 'Show']]]],
        34 => ['tray_show', []],
        35 => ['tray_hide', []],
        36 => ['clipboard_read', []],
        37 => ['clipboard_write', ['text' => '']],
        38 => ['notify', ['title' => 'TypePHP', 'message' => 'selftest']],
        39 => ['window_focus', []],
        40 => ['async_job_start', ['kind' => 'docker_inventory', 'refresh' => true]],
        41 => ['db_sql_query', ['engine' => 'evil', 'sql' => 'SELECT 1']],
        42 => ['db_sql_query', ['engine' => 'mysql', 'sql' => 'DROP TABLE users']],
        43 => ['window_state_save', ['width' => 10, 'height' => 10]],
        44 => ['system_settings', []],
        45 => ['db_credentials_get', ['engine' => 'mysql']],
        46 => ['db_mysql_rows', ['engine' => 'mysql', 'table' => 'bad;table']],
        47 => ['db_mysql_tables', ['engine' => 'mysql', 'host' => 'evil.example']],
        48 => ['project_list', []],
        49 => ['project_add', ['path' => $home . '/missing']],
        50 => ['project_remove', ['path' => $home . '/missing']],
        51 => ['projects', []],
        52 => ['project_open', ['path' => $home, 'target' => 'vscode']],
        53 => ['project_open', ['path' => $home, 'target' => 'unknown']],
        54 => ['project_open', ['path' => $home . '/missing', 'target' => 'vscode']],
        55 => ['unknown_command', []],
        56 => ['system_settings', []],
    ];
    $rejections = [43 => 'invalid window size', 55 => 'command not allowed', 56 => 'command not allowed'];
    $errors = [
        13 => 'extension not found: swoole_loader',
        14 => 'explicit PHP installation path required',
        20 => 'invalid container name or id', 21 => 'invalid service unit',
        22 => 'invalid package name', 23 => 'invalid search query',
        24 => 'invalid container name or id', 25 => 'invalid image reference',
        29 => 'invalid redis key', 30 => 'invalid or missing SQLite file',
        41 => 'unsupported database engine',
        42 => 'only a single read-only SELECT/SHOW/DESCRIBE/EXPLAIN statement is allowed',
        46 => 'invalid table name', 47 => 'only loopback database connections are allowed',
        49 => 'invalid or missing project directory', 52 => 'project not registered',
        53 => 'unknown open target', 54 => 'invalid project directory',
    ];
    $fields = [
        1 => 'version', 2 => 'items', 3 => 'items', 4 => 'path', 5 => 'items', 6 => 'ini',
        9 => 'running', 10 => 'running', 11 => 'items', 12 => 'file', 15 => 'sources',
        16 => 'sources', 17 => 'containers', 18 => 'units', 19 => 'packages',
        26 => 'items', 27 => 'metrics', 28 => 'items', 31 => 'job_id', 32 => 'job_id',
        33 => 'icon_bytes', 34 => 'ok', 35 => 'ok', 36 => 'text', 37 => 'bytes',
        38 => 'shown', 39 => 'ok', 40 => 'job_id', 44 => 'tray_enabled',
        45 => 'credentials', 48 => 'projects', 50 => 'removed', 51 => 'projects',
    ];
    $ok = 0;
    $failures = [];
    foreach ($requests as $number => $case) {
        $id = (int)$number;
        $request = ['id' => $id, 'cmd' => $case[0], 'payload' => $case[1],
            'origin' => $id === 56 ? 'https://example.invalid' : 'about:blank'];
        $detail = typephp_dispatch((string)json_encode($request));
        $data = json_decode($detail, true);
        $pass = is_array($data) && typephp_selftest_matches($data, $id,
            (string)($rejections[$id] ?? ''), (string)($errors[$id] ?? ''), (string)($fields[$id] ?? ''));
        if ($pass && $case[0] === 'async_job_start') {
            $pass = typephp_selftest_wait($data['result'], (string)$case[1]['kind'], $detail);
        }
        if ($pass && $id === 6) {
            $edit = typephp_config_edit($ini, ['line' => 2, 'revision' => typephp_config_revision($ini),
                'key' => 'max_execution_time', 'value' => '60'], false);
            $pass = $edit['ok'] && file_get_contents($ini) === "memory_limit = 256M\nmax_execution_time = 60\n";
        }
        if ($pass && $id === 12) {
            $pass = strpos((string)file_get_contents($conf), 'pm.max_children = 5') !== false;
        }
        if ($pass) {
            $ok++;
        } else {
            $failures[] = (string)$id . '/' . (string)$case[0] . '=' . $detail;
        }
    }
    $assets = typephp_asset_read('ui/style.css') !== '' && typephp_asset_read('ui/assets/logo.png') !== ''
        && typephp_asset_read('ui/vendor/jquery.min.js') !== '' && typephp_tray_icon_bytes() !== ''
        && typephp_asset_read('../src/main.php') === ''
        && is_file(__DIR__ . '/../vendor/autoload.php')
        && is_file(__DIR__ . '/../vendor/composer/installed.php')
        && is_file(__DIR__ . '/../vendor/swoole/typephp-gui/framework/core/Registry.php')
        && is_file(__DIR__ . '/../composer.lock')
        && !php_ini_scanned_files()
        && ((bool)php_ini_loaded_file() === typephp_is_windows());
    echo 'EMBEDDED_SELFTEST=' . ($assets ? 'ok' : 'fail') . "\n";
    echo 'IPC_SELFTEST=ok=' . $ok . ' failed=' . count($failures) . ' asset=' . ($assets ? 'ok' : 'fail')
        . ' errors=' . implode(' | ', $failures) . "\n";
    return $assets && count($failures) === 0;
}

function typephp_selftest_navigation(): bool
{
    $nav = new Navigation();
    $descriptions = typephp_module_descriptions();
    return substr_count($nav->renderButtons(), 'data-cmd=') === count(ModuleId::cases())
        && $descriptions[0] !== '';
}

/** Reopening in the same process exercises teardown of per-window callbacks. */
function typephp_selftest_webview(): bool
{
    $rounds = (int)getenv('TYPEPHP_WEBVIEW_SELFTEST');
    if ($rounds < 1 || $rounds > 10) {
        $rounds = 1;
    }
    $policy = (string)getenv('TYPEPHP_WEBVIEW_CSP');
    $expected = $policy !== '' ? $policy : typephp_default_csp();
    $template = (string)file_get_contents(__DIR__ . '/../ui/selftest.html');
    if ($template === '') {
        return false;
    }
    // Custom policies may intentionally disallow images.
    $html = (string)str_replace(
        ['"__EXPECTED_POLICY__"', '"__CHECK_ASSET__"'],
        [(string)json_encode($expected), $policy === '' ? 'true' : 'false'],
        $template
    );
    for ($i = 0; $i < $rounds; $i++) {
        webview_set_initial_geometry(-32000, -32000, 640, 400, 0);
        if (typephp_box_run('Box selftest', $html, true) !== 0) {
            return false;
        }
    }
    return true;
}

function typephp_selftest_await(array $job): array
{
    $until = microtime(true) + 3.0;
    while (($job['state'] ?? '') === 'running' && microtime(true) < $until) {
        usleep(10000);
        $job = typephp_async_job_status($job);
    }
    return $job;
}

// Run after the IPC cases have edited the temporary PHP and FPM files.
function typephp_selftest_containers(): bool
{
    $home = typephp_home_dir();
    $lib = typephp_is_windows() ? '/ext/php_fixture.dll' : '/ext/fixture.so';
    if (!mkdir($home . '/ext', 0700) || !mkdir($home . '/conf.d', 0700)
        || file_put_contents($home . $lib, '') === false
        || file_put_contents($home . '/conf.d/99-test.ini', "memory_limit = 512M\nzend_extension = fixture\n") === false
        || file_put_contents($home . '/nginx.conf', "include logs.conf;\n") === false
        || file_put_contents($home . '/logs.conf', "error_log fixture.log;\n") === false) {
        return false;
    }

    $installs = typephp_scan_php_installs();
    $install = $installs[0];
    // Rebind the same boxed vector inside a loop. Neither branch should share files.
    foreach (['php', 'fpm', 'php'] as $scope) {
        if ($scope === 'php') {
            $files = typephp_scan_ini_files($install);
        } else {
            $files = typephp_fpm_config_files($install, typephp_probe_fpm($install, [], false));
        }
        if (count($files) !== ($scope === 'php' ? 2 : 1)) return false;
    }
    // Each result owns its native objects. A later scan must replace the previous list.
    foreach ([true, false, true] as $withConfig) {
        $sources = typephp_log_sources($install, $withConfig ? $home . '/nginx.conf' : '');
        $found = false;
        foreach ($sources as $source) {
            if ($source->path === $home . '/fixture.log') $found = true;
        }
        if ($found !== $withConfig) return false;
    }
    unset($sources);
    if (isset($sources)) return false;

    $jobs = [];
    foreach (['extension_list', 'phpini_get', 'fpm_status'] as $kind) {
        $jobs[$kind] = typephp_async_job_start(['kind' => $kind, 'args' => ['path' => $home, 'refresh' => true]]);
    }
    foreach ($jobs as $kind => $job) {
        $reply = typephp_selftest_await($job);
        if ($reply['state'] !== 'done') {
            echo 'CONTAINER_JOB_ERROR=' . (string)json_encode($reply) . "\n";
            return false;
        }
        $result = $reply['result'];
        if ($kind === 'extension_list') {
            $ext = $result['items'][0] ?? [];
            if (($ext['name'] ?? '') !== 'fixture' || ($ext['state'] ?? '') !== 'enabled'
                || ($ext['zend'] ?? false) !== true) return false;
        } elseif ($kind === 'phpini_get') {
            $matched = 0;
            foreach ($result['items'] as $row) {
                if ($row['key'] === 'memory_limit') {
                    if ($row['value'] !== '512M' || basename($row['source']) !== '99-test.ini') return false;
                    $matched++;
                }
            }
            if ($matched !== 1 || count($result['files']) !== 2) return false;
        } elseif (($result['config_items'][0]['value'] ?? '') !== '5' || count($result['config_files']) !== 1) {
            return false;
        }
    }
    return true;
}

function typephp_selftest_threads(): bool
{
    $writers = [];
    foreach (['a', 'b', 'c'] as $writer) {
        $writers[$writer] = typephp_async_job_start(['kind' => 'nginx_status', 'args' => ['writer' => $writer]]);
    }
    foreach ($writers as $writer => $request) {
        $response = typephp_selftest_await($request);
        if (($response['result']['writer'] ?? '') !== $writer) {
            echo 'THREAD_CACHE_ERROR=' . (string)json_encode($response) . "\n";
            return false;
        }
    }
    if (!typephp_projects_save([['path' => 'one'], ['path' => 'two']])) return false;
    $first = typephp_async_job_start(['kind' => 'project_remove', 'args' => ['path' => 'one']]);
    $second = typephp_async_job_start(['kind' => 'project_remove', 'args' => ['path' => 'two']]);
    $a = typephp_selftest_await($first);
    $b = typephp_selftest_await($second);
    if (empty($a['result']['removed']) || empty($b['result']['removed']) || count(typephp_projects_load()) !== 0) {
        return false;
    }
    $rejected = typephp_async_job_start(['kind' => 'window_close']);
    if ($rejected['state'] !== 'failed') return false;
    $slow = [];
    for ($i = 0; $i < 3; $i++) {
        $slow[] = typephp_async_job_start(['kind' => 'runtimes']);
    }
    $queued = typephp_async_job_start(['kind' => 'logs']);
    if (($queued['phase'] ?? '') !== 'queued') return false;
    $canceled = typephp_async_job_status($queued, true);
    if ($canceled['state'] !== 'canceled') return false;
    $quick = typephp_async_job_start(['kind' => 'php_list', 'args' => ['refresh' => true]]);
    $cancel = typephp_async_job_status($slow[0], true);
    $done = typephp_selftest_await($quick);
    $again = typephp_async_job_status($quick);
    $failed = typephp_selftest_await(typephp_async_job_start(['kind' => 'logs']));
    $until = microtime(true) + 1.0;
    do {
        usleep(1000);
        $other = typephp_async_job_status($slow[1]);
    } while (($other['progress'] ?? 0) < 25 && microtime(true) < $until);
    $stopped = typephp_selftest_await($cancel);
    $ok = $stopped['state'] === 'canceled' && $other['state'] === 'running' && $other['progress'] === 25
        && $done['state'] === 'done' && ($done['result']['items'][0]['name'] ?? '') === 'php-fixture'
        && $again['state'] === 'done' && $again['finished'] === $done['finished']
        && $failed['state'] === 'failed' && ($failed['error'] ?? '') === 'fixture failure';
    // Two live workers must stop before resources owned by the GUI can be released.
    typephp_async_cleanup_all();
    $released = typephp_async_job_status($slow[1]);
    return $ok && $released['state'] === 'failed';
}

function typephp_selftest_registry(): bool
{
    $routes = typephp_registry();
    foreach (typephp_job_commands() as $command) {
        if (!desktop_allowed($routes, 'worker', (string)$command)) {
            return false;
        }
    }
    foreach (['dialog_open', 'clipboard_read', 'notify', 'service_start', 'async_job_start'] as $cmd) {
        if (!desktop_allowed($routes, 'main', $cmd) || desktop_allowed($routes, 'worker', $cmd)
            || desktop_allowed($routes, 'other', $cmd)) {
            return false;
        }
    }
    $denied = desktop_dispatch($routes, 'worker', '{"id":1,"cmd":"clipboard_read","source":"main"}');
    $reply = json_decode($denied, true);
    return is_array($reply) && $reply['ok'] === false && $reply['error'] === 'command not allowed';
}

function typephp_run_selftests(): bool
{
    if (!typephp_is_selftest()) {
        return false;
    }
    $home = sys_get_temp_dir() . '/box-test-' . uniqid();
    if (!mkdir($home, 0700)) {
        return false;
    }
    $ok = false;
    try {
        if (putenv('TYPEPHP_BOX_TEST_HOME=' . $home) && typephp_home_dir() === $home && mkdir($home . '/etc', 0700)
            && file_put_contents($home . '/php.ini', "memory_limit = 128M\n;max_execution_time = 30\n") !== false
            && file_put_contents($home . '/etc/php-fpm.conf', "pm.max_children = 3\n") !== false) {
            $navigationOk = typephp_selftest_navigation();
            echo 'NAV_SELFTEST=' . ($navigationOk ? 'ok' : 'fail') . "\n";
            $registryOk = typephp_selftest_registry();
            echo 'REGISTRY_SELFTEST=' . ($registryOk ? 'ok' : 'fail') . "\n";
            $ok = $registryOk && typephp_ipc_selftest() && $navigationOk;
            if ($ok) {
                $ok = typephp_selftest_containers();
                echo 'CONTAINER_SELFTEST=' . ($ok ? 'ok' : 'fail') . "\n";
            }
            if ($ok) {
                $ok = typephp_selftest_threads();
                echo 'THREAD_SELFTEST=' . ($ok ? 'ok' : 'fail') . "\n";
            }
            if ($ok && getenv('TYPEPHP_WEBVIEW_SELFTEST') !== false) {
                $ok = typephp_selftest_webview();
                echo 'WEBVIEW_SELFTEST=' . ($ok ? 'ok' : 'fail') . "\n";
            }
        }
    } catch (Throwable $e) {
        echo 'SELFTEST_ERROR=' . $e->getMessage() . "\n";
        $ok = false;
    }
    typephp_async_cleanup_all();
    foreach (['/.typephp/box/backups', '/.typephp/box/cache', '/.typephp/box', '/.typephp', '/etc', '/conf.d', '/ext', ''] as $suffix) {
        $dir = $home . $suffix;
        if (!is_dir($dir)) {
            continue;
        }
        $files = glob($dir . '/*');
        if (is_array($files)) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
        if (!rmdir($dir)) {
            $ok = false;
        }
    }
    return $ok;
}
