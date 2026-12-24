<?php

/** Backend command routing. Business logic lives in TypePHP; OS-specific
 *  primitives are exposed through cpp/webview.stub.php as needed. */
function typephp_route(ModuleId $id, array $payload): array
{
    return match ($id) {
        ModuleId::Overview => typephp_cmd_overview($payload),
        ModuleId::PhpVersions => typephp_cmd_php_list(),
        ModuleId::Runtimes => typephp_cmd_languages(),
        ModuleId::Extensions => typephp_cmd_extension_list($payload),
        ModuleId::Fpm => typephp_cmd_fpm_status($payload),
        ModuleId::PhpIni => typephp_cmd_php_ini($payload),
        ModuleId::RuntimeLibs => typephp_cmd_runtime_libs(),
        ModuleId::Swoole => typephp_cmd_swoole_status($payload),
        ModuleId::Logs => typephp_cmd_logs($payload),
        ModuleId::Nginx => typephp_cmd_nginx_status($payload),
        ModuleId::Docker => typephp_cmd_docker($payload),
        ModuleId::Systemd => typephp_cmd_systemd($payload),
        ModuleId::Apt => typephp_cmd_apt($payload),
        ModuleId::Databases => typephp_cmd_databases($payload),
    };
}

function typephp_cmd_app_info(): AppInfo
{
    $info = new AppInfo();
    $info->home = (string)getenv('HOME');
    $info->phpVersion = (string)PHP_VERSION;
    $info->os = (string)PHP_OS_FAMILY;
    $info->installDir = $info->home . '/.typephp';
    return $info;
}

/** Aggregate runtime status for the overview dashboard. */
function typephp_cmd_overview(array $payload): array
{
    $cached = typephp_cache_get('overview', typephp_cache_force($payload) ? -1 : 30);
    if (count($cached) > 0) {
        return $cached;
    }
    $info = typephp_cmd_app_info()->toPayload();
    $installs = std::vector<PhpInstallation>();
    typephp_scan_php_installs($installs);
    $masters = std::map<string, int>();
    typephp_scan_fpm_processes($masters);
    $swooleEnabled = 0;
    $fpmInstalls = 0;
    foreach ($installs as $candidate) {
        $swoole = typephp_probe_swoole($candidate, false);
        if ($swoole->enabled) {
            $swooleEnabled++;
        }
        $fpm = typephp_probe_fpm($candidate, $masters, false);
        if ($fpm->fpmBinary !== '') {
            $fpmInstalls++;
        }
    }
    $logs = typephp_cmd_logs([]);
    $info['php_installs'] = count($installs);
    $info['swoole_enabled'] = $swooleEnabled;
    $info['fpm_installs'] = $fpmInstalls;
    $info['nginx'] = typephp_cmd_nginx_status([]);
    $info['log_sources'] = count($logs['sources'] ?? []);
    $info['saved_install'] = typephp_saved_install_path();
    $info['system'] = typephp_cmd_system_info();
    $info['languages'] = typephp_cmd_languages();
    $info['env'] = typephp_cmd_env_vars();
    typephp_cache_set('overview', $info);
    return $info;
}

/** Scan all compiled PHP installations and marshal at the JSON boundary. */
function typephp_cmd_php_list(): array
{
    $cached = typephp_cache_get('php_list', 300);
    if (count($cached) > 0) {
        return $cached;
    }
    $installs = std::vector<PhpInstallation>();
    typephp_scan_php_installs($installs);
    $items = [];
    foreach ($installs as $install) {
        $items[] = $install->toPayload();
    }
    $result = [
        'total' => count($items),
        'items' => $items,
    ];
    typephp_cache_set('php_list', $result);
    return $result;
}

/** List .so extensions of the selected PHP installation with ini state. */
function typephp_cmd_extension_list(array $payload): array
{
    $installs = std::vector<PhpInstallation>();
    typephp_scan_php_installs($installs);
    $install = typephp_cmd_install_target($installs, $payload);
    if ($install === null) {
        return ['error' => 'PHP installation not found'];
    }
    $extensions = std::vector<PhpExtension>();
    typephp_scan_extensions($install, $extensions);
    $items = [];
    foreach ($extensions as $ext) {
        $items[] = $ext->toPayload();
    }
    return [
        'install' => $install->name,
        'version' => $install->version,
        'ini_path' => $install->iniPath,
        'extension_dir' => $install->extensionDir,
        'total' => count($items),
        'items' => $items,
    ];
}

/** Read php.ini directives of the selected installation. */
function typephp_cmd_php_ini(array $payload): array
{
    $installs = std::vector<PhpInstallation>();
    typephp_scan_php_installs($installs);
    $install = typephp_cmd_install_target($installs, $payload);
    if ($install === null) {
        return ['error' => 'PHP installation not found'];
    }
    $entries = std::vector<PhpIniEntry>();
    typephp_scan_php_ini($install, $entries);
    $items = [];
    foreach ($entries as $entry) {
        $items[] = $entry->toPayload();
    }
    $files = [];
    foreach (typephp_scan_ini_files($install) as $iniFile) {
        $files[] = $iniFile;
    }
    return [
        'install' => $install->name,
        'version' => $install->version,
        'ini_path' => $install->iniPath,
        'files' => $files,
        'total' => count($items),
        'items' => $items,
    ];
}

/** Discover runtime shared libraries used by TypePHP and PHP installs. */
function typephp_cmd_runtime_libs(): array
{
    $installs = std::vector<PhpInstallation>();
    typephp_scan_php_installs($installs);
    $libs = std::vector<RuntimeLibEntry>();
    typephp_scan_runtime_libs($installs, $libs);
    $items = [];
    foreach ($libs as $lib) {
        $items[] = $lib->toPayload();
    }
    return [
        'phpx_home' => (string)getenv('PHPX_HOME'),
        'ld_library_path' => (string)getenv('LD_LIBRARY_PATH'),
        'php_version' => (string)PHP_VERSION,
        'total' => count($items),
        'items' => $items,
    ];
}

/** Inspect Swoole extension availability across PHP installations. */
function typephp_cmd_swoole_status(array $payload): array
{
    $key = 'swoole_status:' . (string)($payload['path'] ?? '');
    $cached = typephp_cache_get($key, typephp_cache_force($payload) ? -1 : 60);
    if (count($cached) > 0) {
        return $cached;
    }
    $installs = std::vector<PhpInstallation>();
    typephp_scan_php_installs($installs);
    $install = typephp_cmd_install_target($installs, $payload);
    if ($install === null) {
        return ['error' => 'PHP installation not found'];
    }
    $status = typephp_probe_swoole($install, true);
    $all = [];
    foreach ($installs as $candidate) {
        $one = typephp_probe_swoole($candidate, false);
        $all[] = [
            'name' => $one->install,
            'version' => $one->version,
            'enabled' => $one->enabled,
            'so_path' => $one->soPath,
        ];
    }
    $result = $status->toPayload();
    $result['installs'] = $all;
    typephp_cache_set($key, $result);
    return $result;
}

/** Inspect PHP-FPM binaries, configs and running master processes. */
function typephp_cmd_fpm_status(array $payload): array
{
    $key = 'fpm_status:' . (string)($payload['path'] ?? '');
    $cached = typephp_cache_get($key, typephp_cache_force($payload) ? -1 : 10);
    if (count($cached) > 0) {
        return $cached;
    }
    $installs = std::vector<PhpInstallation>();
    typephp_scan_php_installs($installs);
    $install = typephp_cmd_install_target($installs, $payload);
    if ($install === null) {
        return ['error' => 'PHP installation not found'];
    }
    $masters = std::map<string, int>();
    typephp_scan_fpm_processes($masters);
    $status = typephp_probe_fpm($install, $masters, true);
    $all = [];
    foreach ($installs as $candidate) {
        $one = typephp_probe_fpm($candidate, $masters, false);
        $all[] = [
            'name' => $one->install,
            'version' => $one->version,
            'fpm_binary' => $one->fpmBinary,
            'running' => $one->running,
            'master_pid' => $one->masterPid,
        ];
    }
    $result = $status->toPayload();
    $result['installs'] = $all;
    $configEntries = std::vector<FpmConfigEntry>();
    typephp_scan_fpm_config($install, $configEntries);
    $configItems = [];
    foreach ($configEntries as $entry) {
        $configItems[] = $entry->toPayload();
    }
    $configFiles = [];
    foreach (typephp_fpm_config_files($install) as $file) {
        $configFiles[] = (string)$file;
    }
    $result['config_items'] = $configItems;
    $result['config_files'] = $configFiles;
    typephp_cache_set($key, $result);
    return $result;
}

/** Inspect Nginx binary, config and running master process. */
function typephp_cmd_nginx_status(array $payload): array
{
    $cached = typephp_cache_get('nginx_status', typephp_cache_force($payload) ? -1 : 30);
    if (count($cached) > 0) {
        return $cached;
    }
    $masters = std::map<string, int>();
    typephp_scan_nginx_processes($masters);
    $status = typephp_probe_nginx($masters, true);
    $result = $status->toPayload();
    typephp_cache_set('nginx_status', $result);
    return $result;
}

/** Fixed-size description table for all navigation modules. */
function typephp_module_descriptions(): std::array<string, 14>
{
    $serviceDesc = typephp_is_macos()
        ? 'launchd 服务只读列表'
        : 'Systemd Service 状态与启停';
    $packageDesc = typephp_is_macos()
        ? 'Homebrew Formula 安装/升级/卸载'
        : 'apt 软件包与可升级项管理';
    return std::array<string, 14>([
        '应用概览与运行环境',
        'PHP error log、PHP-FPM 与 Nginx 日志查看',
        'PHP 版本安装与切换',
        'Node.js / Java / Go / Rust 运行时探测',
        'PHP-FPM 进程启停与状态监控',
        'Nginx 服务状态与日志',
        'PHP 扩展安装/卸载与启用状态',
        'php.ini 配置项读取与编辑',
        'libphp.so / libphpx.so 探测与版本管理',
        'Swoole 扩展与运行状态',
        'Docker 容器与镜像管理',
        $serviceDesc,
        $packageDesc,
        '数据库客户端、服务状态与 Redis / SQLite 管理',
    ]);
}

/** Exercise #[Native] class/enum and std::array/std::vector in AOT code. */
function typephp_selftest(): string
{
    $nav = new Navigation();
    $buttons = $nav->renderButtons();
    $versions = std::vector<PhpInstallation>();
    typephp_scan_php_installs($versions);
    $descriptions = typephp_module_descriptions();
    $exts = typephp_cmd_extension_list([]);
    $detail = typephp_route_action(ActionId::PhpDetail, []);
    $iniEntries = std::vector<PhpIniEntry>();
    typephp_scan_php_ini($versions[0], $iniEntries);
    $runtimeLibs = std::vector<RuntimeLibEntry>();
    typephp_scan_runtime_libs($versions, $runtimeLibs);
    $fpmMasters = std::map<string, int>();
    typephp_scan_fpm_processes($fpmMasters);
    $fpmCount = 0;
    foreach ($versions as $candidate) {
        $fpm = typephp_probe_fpm($candidate, $fpmMasters, false);
        if ($fpm->fpmBinary !== '') {
            $fpmCount++;
        }
    }
    $logs = typephp_cmd_logs([]);
    $logCount = count($logs['sources'] ?? []);
    $nginx = typephp_cmd_nginx_status([]);
    $swooleEnabled = 0;
    $swooleVersionSample = '';
    foreach ($versions as $candidate) {
        $swoole = typephp_probe_swoole($candidate, $swooleVersionSample === '');
        if ($swoole->enabled) {
            $swooleEnabled++;
            if ($swooleVersionSample === '') {
                $swooleVersionSample = $swoole->swooleVersion;
            }
        }
    }
    $tmpIni = '/tmp/typephp-flyenv-ini-selftest.ini';
    file_put_contents($tmpIni, "memory_limit = 128M\n;max_execution_time = 30\n");
    $setCommented = typephp_set_php_ini_directive($tmpIni, 'max_execution_time', '60');
    $setAppended = typephp_set_php_ini_directive($tmpIni, 'opcache.enable', '1');
    $written = (string)file_get_contents($tmpIni);
    unlink($tmpIni);
    $iniWriteOk = $setCommented && $setAppended
        && strpos($written, 'max_execution_time = 60') !== false
        && strpos($written, 'opcache.enable = 1') !== false;
    $fpmEntries = std::vector<FpmConfigEntry>();
    typephp_scan_fpm_config($versions[0], $fpmEntries);
    $languages = typephp_cmd_languages();
    $langInstalled = 0;
    foreach ($languages['items'] as $lang) {
        if ($lang['installed']) {
            $langInstalled++;
        }
    }
    $system = typephp_cmd_system_info();
    $tmpFpm = '/tmp/typephp-flyenv-fpm-selftest.conf';
    file_put_contents($tmpFpm, "pm = dynamic\n;pm.max_children = 5\n");
    $fpmWriteOk = typephp_set_fpm_directive($tmpFpm, 'pm.max_children', '12')
        && strpos((string)file_get_contents($tmpFpm), 'pm.max_children = 12') !== false;
    unlink($tmpFpm);
    return 'buttons=' . substr_count($buttons, 'data-cmd=')
        . ' versions=' . count($versions)
        . ' descriptions=' . count($descriptions)
        . ' extensions=' . (int)($exts['total'] ?? 0)
        . ' ini=' . count($iniEntries)
        . ' ini_write=' . ($iniWriteOk ? 'ok' : 'fail')
        . ' libs=' . count($runtimeLibs)
        . ' swoole=' . $swooleEnabled
        . ' swoole_ver=' . $swooleVersionSample
        . ' fpm=' . $fpmCount
        . ' fpm_masters=' . count($fpmMasters)
        . ' log_sources=' . $logCount
        . ' nginx=' . (($nginx['running'] ?? false) ? 'up' : 'down')
        . ' nginx_conf=' . strlen((string)($nginx['conf_path'] ?? ''))
        . ' fpm_cfg=' . count($fpmEntries)
        . ' fpm_write=' . ($fpmWriteOk ? 'ok' : 'fail')
        . ' langs=' . $langInstalled
        . ' cpu=' . (int)($system['cpu']['logical'] ?? 0)
        . ' os=' . (string)($system['os']['id'] ?? '')
        . ' configure_len=' . strlen((string)($detail['configure_options'] ?? ''))
        . ' env=' . count(typephp_cmd_env_vars())
        . ' first=' . $descriptions[0];
}

function typephp_cmd_planned(ModuleId $id, string $description): array
{
    $info = new ModuleInfo();
    $info->id = $id;
    $info->description = $description;
    $info->ready = $id->ready();
    return [
        'status' => $info->ready ? 'ready' : 'planned',
        'command' => $info->id->value,
        'description' => $info->description,
        'items' => [],
    ];
}
