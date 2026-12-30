<?php

/** Backend command routing. Business logic lives in TypePHP; OS-specific
 *  primitives are exposed through TypePHP GUI as needed. */
function typephp_route(ModuleId $id, array $payload): array
{
    return match ($id) {
        ModuleId::Overview => typephp_cmd_overview($payload),
        ModuleId::PhpVersions => typephp_cmd_php_list($payload),
        ModuleId::Runtimes => typephp_cmd_languages($payload),
        ModuleId::Fpm => typephp_cmd_fpm_status($payload),
        ModuleId::Logs => typephp_cmd_logs($payload),
        ModuleId::Settings => typephp_cmd_system_settings(),
        ModuleId::Nginx => typephp_cmd_nginx_status($payload),
        ModuleId::Docker => typephp_cmd_docker($payload),
        ModuleId::Systemd => typephp_cmd_systemd($payload),
        ModuleId::Apt => typephp_cmd_apt($payload),
        ModuleId::Databases => typephp_cmd_databases($payload),
        ModuleId::Projects => typephp_cmd_projects($payload, 'project_list'),
    };
}

function typephp_cmd_app_info(): AppInfo
{
    $info = new AppInfo();
    $release = typephp_release_info();
    $info->name = (string)$release['name'];
    $info->version = (string)$release['version'];
    $info->home = str_replace('\\', '/', typephp_home_dir());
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
        $release = typephp_release_info();
        $cached['name'] = $release['name'];
        $cached['version'] = $release['version'];
        return $cached;
    }
    $info = typephp_cmd_app_info()->toPayload();
    $installs = typephp_scan_php_installs();
    $fpmInstalls = 0;
    foreach ($installs as $candidate) {
        if (typephp_fpm_binary($candidate) !== '') {
            $fpmInstalls++;
        }
    }
    $nginx = typephp_cmd_nginx_status($payload);
    $info['php_installs'] = count($installs);
    $info['fpm_installs'] = $fpmInstalls;
    $info['nginx'] = $nginx;
    // Reuse the selected installation and Nginx snapshot. Never read a log tail here.
    $info['log_sources'] = 0;
    $selected = typephp_cmd_install_target($installs, []);
    if ($selected !== null) {
        $sources = typephp_log_sources($selected, (string)($nginx['conf_path'] ?? ''));
        $info['log_sources'] = count($sources);
    }
    $info['saved_install'] = typephp_saved_install_path();
    typephp_job_checkpoint(35);
    $info['system'] = typephp_cmd_system_info($payload);
    typephp_job_checkpoint(60);
    $info['languages'] = typephp_cmd_languages($payload);
    typephp_job_checkpoint(90);
    $info['env'] = typephp_cmd_env_vars($payload);
    typephp_cache_set('overview', $info);
    return $info;
}

/** Scan all compiled PHP installations and marshal at the JSON boundary. */
function typephp_cmd_php_list(array $payload = []): array
{
    $cached = typephp_cache_get('php_list_v2', typephp_cache_force($payload) ? -1 : 300);
    if (count($cached) > 0) {
        return $cached;
    }
    $installs = typephp_scan_php_installs();
    $items = [];
    foreach ($installs as $install) {
        $items[] = $install->toPayload();
    }
    $result = [
        'total' => count($items),
        'items' => $items,
    ];
    typephp_cache_set('php_list_v2', $result);
    return $result;
}

/** List .so extensions of the selected PHP installation with ini state. */
function typephp_cmd_extension_list(PhpInstallation $install): array
{
    $items = typephp_extension_items($install);
    return [
        'install' => $install->name,
        'install_path' => $install->path,
        'managed' => $install->source !== PhpSource::System,
        'version' => $install->version,
        'ini_path' => $install->iniPath,
        'extension_dir' => $install->extensionDir,
        'total' => count($items),
        'items' => $items,
    ];
}

/** Read php.ini directives of the selected installation. */
function typephp_cmd_php_ini(PhpInstallation $install): array
{
    $iniFiles = typephp_scan_ini_files($install);
    $items = typephp_config_items($iniFiles);
    $files = [];
    foreach ($iniFiles as $iniFile) {
        $files[] = $iniFile;
    }
    return [
        'install' => $install->name,
        'install_path' => $install->path,
        'managed' => $install->source !== PhpSource::System,
        'version' => $install->version,
        'ini_path' => $install->iniPath,
        'files' => $files,
        'total' => count($items),
        'items' => $items,
    ];
}

/** Inspect PHP-FPM binaries, configs and running master processes. */
function typephp_cmd_fpm_status(array $payload): array
{
    $key = 'fpm_status_v3:' . (string)($payload['path'] ?? '');
    $cached = typephp_cache_get($key, typephp_cache_force($payload) ? -1 : 10);
    if (count($cached) > 0) {
        return $cached;
    }
    $installs = typephp_scan_php_installs();
    $install = typephp_cmd_install_target($installs, $payload);
    if ($install === null) {
        return ['error' => 'PHP installation not found'];
    }
    $masters = typephp_scan_fpm_processes();
    $status = typephp_probe_fpm($install, $masters, true);
    $all = [];
    foreach ($installs as $candidate) {
        $one = $candidate->path === $install->path
            ? $status : typephp_probe_fpm($candidate, $masters, false);
        $all[] = [
            'name' => $one->install,
            'version' => $one->version,
            'fpm_binary' => $one->fpmBinary,
            'running' => $one->running,
            'master_pid' => $one->masterPid,
        ];
    }
    $result = $status->toPayload();
    $result['install_path'] = $install->path;
    $result['managed'] = $install->source !== PhpSource::System;
    $result['installs'] = $all;
    $files = typephp_fpm_config_files($install, $status);
    $configItems = typephp_config_items($files, true);
    $configFiles = [];
    foreach ($files as $file) {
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
function typephp_module_descriptions(): std::array<string, 13>
{
    if (typephp_is_windows()) {
        $serviceDesc = 'Windows 服务状态与启停';
        $packageDesc = 'winget / 已安装程序列表';
    } else if (typephp_is_macos()) {
        $serviceDesc = 'launchd 服务只读列表';
        $packageDesc = 'Homebrew Formula 安装/升级/卸载';
    } else {
        $serviceDesc = 'Systemd Service 状态与启停';
        $packageDesc = 'apt 软件包与可升级项管理';
    }
    return std::array<string, 13>([
        '应用概览与运行环境',
        'PHP error log、PHP-FPM 与 Nginx 日志查看',
        '系统设置（托盘启用等）',
        'PHP 版本安装与切换',
        'Node.js / Java / Go / Rust 运行时探测',
        'PHP-FPM 进程启停与状态监控',
        'Nginx 服务状态与日志',
        'PHP 扩展安装/卸载与启用状态',
        'php.ini 配置项读取与编辑',
        'Docker 容器与镜像管理',
        $serviceDesc,
        $packageDesc,
        '数据库客户端、服务状态与 Redis / SQLite 管理',
    ]);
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
