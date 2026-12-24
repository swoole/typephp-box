<?php

/** Backend command routing. Business logic lives in TypePHP; OS-specific
 *  primitives are exposed through cpp/webview.stub.php as needed. */
function typephp_route(ModuleId $id, array $payload): array
{
    return match ($id) {
        ModuleId::Overview => typephp_cmd_app_info()->toPayload(),
        ModuleId::PhpVersions => typephp_cmd_php_list(),
        ModuleId::Extensions => typephp_cmd_extension_list($payload),
        ModuleId::Fpm => typephp_cmd_planned($id, 'PHP-FPM 进程启动、停止与状态监控'),
        ModuleId::PhpIni => typephp_cmd_planned($id, 'php.ini 配置项读取与编辑'),
        ModuleId::RuntimeLibs => typephp_cmd_planned($id, 'libphp.so / libphpx.so 探测与版本管理'),
        ModuleId::Swoole => typephp_cmd_planned($id, 'Swoole 扩展与运行状态'),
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

/** Scan all compiled PHP installations and marshal at the JSON boundary. */
function typephp_cmd_php_list(): array
{
    $installs = std::vector<PhpInstallation>();
    typephp_scan_php_installs($installs);
    $items = [];
    foreach ($installs as $install) {
        $items[] = $install->toPayload();
    }
    return [
        'total' => count($items),
        'items' => $items,
    ];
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

/** Fixed-size description table for planned modules. */
function typephp_module_descriptions(): std::array<string, 7>
{
    return std::array<string, 7>([
        '应用概览与运行环境',
        'PHP 版本安装与切换',
        'PHP 扩展安装/卸载与启用状态',
        'PHP-FPM 进程启动、停止与状态监控',
        'php.ini 配置项读取与编辑',
        'libphp.so / libphpx.so 探测与版本管理',
        'Swoole 扩展与运行状态',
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
    return 'buttons=' . substr_count($buttons, 'data-cmd=')
        . ' versions=' . count($versions)
        . ' descriptions=' . count($descriptions)
        . ' extensions=' . (int)($exts['total'] ?? 0)
        . ' configure_len=' . strlen((string)($detail['configure_options'] ?? ''))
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
