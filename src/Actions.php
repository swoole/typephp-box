<?php

/** Non-navigation commands invoked from UI actions. */
#[Native]
enum ActionId: string
{
    case PhpDetail = 'php_detail';
    case ExtensionToggle = 'extension_toggle';
}

function typephp_route_action(ActionId $id, array $payload): array
{
    $installs = std::vector<PhpInstallation>();
    typephp_scan_php_installs($installs);
    $install = typephp_cmd_install_target($installs, $payload);
    if ($install === null) {
        return ['error' => 'PHP installation not found'];
    }

    return match ($id) {
        ActionId::PhpDetail => typephp_action_php_detail($install),
        ActionId::ExtensionToggle => typephp_action_extension_toggle($install, $payload),
    };
}

function typephp_action_php_detail(PhpInstallation $install): array
{
    $phpConfig = $install->path . '/bin/php-config';
    $configure = '';
    if (is_file($phpConfig)) {
        $configure = trim((string)shell_exec(
            escapeshellarg($phpConfig) . ' --configure-options 2>/dev/null'
        ));
    }
    $sapis = std::vector<string>();
    $candidates = [
        $install->path . '/bin/php-fpm',
        $install->path . '/sbin/php-fpm',
        $install->path . '/bin/php-cgi',
        $install->path . '/bin/phpdbg',
    ];
    foreach ($candidates as $bin) {
        if (is_file($bin)) {
            $sapis[] = basename($bin);
        }
    }
    $sapiList = [];
    foreach ($sapis as $sapi) {
        $sapiList[] = $sapi;
    }
    return [
        'name' => $install->name,
        'path' => $install->path,
        'version' => $install->version,
        'configure_options' => $configure,
        'php_binary' => $install->phpBinary,
        'extension_dir' => $install->extensionDir,
        'extension_count' => $install->extensionCount,
        'ini_path' => $install->iniPath,
        'sapis' => $sapiList,
        'zts' => $install->zts,
        'debug' => $install->debug,
        'embed' => $install->embed,
        'asan' => $install->asan,
    ];
}

function typephp_action_extension_toggle(PhpInstallation $install, array $payload): array
{
    $name = isset($payload['name']) ? (string)$payload['name'] : '';
    $enable = isset($payload['enable']) ? (bool)$payload['enable'] : false;
    if ($name === '' || $install->iniPath === '') {
        return ['ok' => false, 'error' => 'missing extension name or php.ini'];
    }
    $iniFile = $install->iniPath;
    foreach (typephp_scan_ini_files($install) as $file) {
        $content = (string)file_get_contents($file);
        if (strpos($content, 'extension=' . $name) !== false) {
            $iniFile = $file;
            break;
        }
    }
    $changed = typephp_toggle_ini_extension($iniFile, $name, $enable);
    if (!$changed) {
        return ['ok' => false, 'error' => 'failed to update ' . $iniFile];
    }
    $extensions = std::vector<PhpExtension>();
    typephp_scan_extensions($install, $extensions);
    $items = [];
    foreach ($extensions as $ext) {
        $items[] = $ext->toPayload();
    }
    return [
        'ok' => true,
        'name' => $name,
        'enabled' => $enable,
        'ini' => $iniFile,
        'install' => $install->name,
        'version' => $install->version,
        'ini_path' => $install->iniPath,
        'items' => $items,
    ];
}
