<?php

/** Non-navigation commands invoked from UI actions. */
#[Native]
enum ActionId: string
{
    case PhpDetail = 'php_detail';
    case ExtensionList = 'extension_list';
    case PhpIniGet = 'phpini_get';
    case ExtensionToggle = 'extension_toggle';
    case PhpIniSet = 'phpini_set';
    case ExtensionDetail = 'extension_detail';
    case FpmStart = 'fpm_start';
    case FpmStop = 'fpm_stop';
    case FpmConfigSet = 'fpm_config_set';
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
        ActionId::ExtensionList => typephp_cmd_extension_list($payload),
        ActionId::PhpIniGet => typephp_cmd_php_ini($payload),
        ActionId::ExtensionToggle => typephp_action_extension_toggle($install, $payload),
        ActionId::PhpIniSet => typephp_action_php_ini_set($install, $payload),
        ActionId::ExtensionDetail => typephp_action_extension_detail($install, $payload),
        ActionId::FpmStart => typephp_action_fpm_control($install, true),
        ActionId::FpmStop => typephp_action_fpm_control($install, false),
        ActionId::FpmConfigSet => typephp_action_fpm_config_set($install, $payload),
    };
}

function typephp_action_php_detail(PhpInstallation $install): array
{
    $key = 'php_detail:' . $install->path;
    $cached = typephp_cache_get($key, 3600);
    if (count($cached) > 0) {
        return $cached;
    }
    $configure = '';
    if (!typephp_is_windows()) {
        $phpConfig = $install->path . '/bin/php-config';
        if (is_file($phpConfig)) {
            $configure = trim((string)shell_exec(
                escapeshellarg($phpConfig) . ' --configure-options 2>/dev/null'
            ));
        }
    }
    $sapis = std::vector<string>();
    $candidates = typephp_is_windows()
        ? [
            $install->path . '/php-cgi.exe',
            $install->path . '/phpdbg.exe',
            $install->path . '/php.exe',
        ]
        : [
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
    $result = [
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
    typephp_cache_set($key, $result);
    return $result;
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
    typephp_cache_clear_dynamic();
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

function typephp_action_php_ini_set(PhpInstallation $install, array $payload): array
{
    $iniFile = isset($payload['file']) ? (string)$payload['file'] : $install->iniPath;
    $key = isset($payload['key']) ? (string)$payload['key'] : '';
    $value = isset($payload['value']) ? (string)$payload['value'] : '';
    $allowed = false;
    foreach (typephp_scan_ini_files($install) as $file) {
        if ($file === $iniFile) {
            $allowed = true;
            break;
        }
    }
    if (!$allowed || !typephp_set_php_ini_directive($iniFile, $key, $value)) {
        return ['ok' => false, 'error' => 'invalid ini file, key or value'];
    }
    $entries = std::vector<PhpIniEntry>();
    typephp_scan_php_ini($install, $entries);
    $items = [];
    foreach ($entries as $entry) {
        $items[] = $entry->toPayload();
    }
    typephp_cache_clear_dynamic();
    return [
        'ok' => true,
        'key' => $key,
        'value' => $value,
        'ini' => $iniFile,
        'items' => $items,
    ];
}

/** Show `php --ri <extension>` output for one installation. */
function typephp_action_extension_detail(PhpInstallation $install, array $payload): array
{
    $name = isset($payload['name']) ? (string)$payload['name'] : '';
    if ($name === '' || preg_match('/^[A-Za-z0-9_]+$/D', $name) !== 1) {
        return ['ok' => false, 'error' => 'invalid extension name'];
    }
    $cacheKey = 'ext_detail:' . $install->path . ':' . $name;
    $cached = typephp_cache_get($cacheKey, 300);
    if (count($cached) > 0) {
        return $cached;
    }
    $extensions = std::vector<PhpExtension>();
    typephp_scan_extensions($install, $extensions);
    $found = false;
    foreach ($extensions as $ext) {
        if ($ext->name === $name) {
            $found = true;
            break;
        }
    }
    if (!$found) {
        return ['ok' => false, 'error' => 'extension not found: ' . $name];
    }
    $redir = typephp_is_windows() ? '2>NUL' : '2>/dev/null';
    $raw = trim((string)shell_exec(
        escapeshellarg($install->phpBinary) . ' --ri ' . escapeshellarg($name) . ' ' . $redir
    ));
    $details = [];
    foreach (explode("\n", $raw) as $line) {
        $line = (string)$line;
        $pos = strpos($line, '=>');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 2));
        if ($key === '' || $key === 'Directive') {
            continue;
        }
        $cols = explode('=>', $value);
        if (count($cols) >= 2) {
            $value = 'Local: ' . trim((string)$cols[0]) . ', Master: ' . trim((string)$cols[1]);
        }
        $details[$key] = $value;
    }
    $result = [
        'ok' => true,
        'name' => $name,
        'install' => $install->name,
        'version' => $install->version,
        'raw' => $raw,
        'details' => $details,
    ];
    typephp_cache_set($cacheKey, $result);
    return $result;
}

/** Start or stop the php-fpm master belonging to one PHP installation. */
function typephp_action_fpm_control(PhpInstallation $install, bool $start): array
{
    $masters = std::map<string, int>();
    typephp_scan_fpm_processes($masters);
    $status = typephp_probe_fpm($install, $masters, true);
    $output = '';
    if ($start) {
        if ($status->running) {
            return [
                'ok' => false,
                'error' => 'php-fpm already running (master PID ' . $status->masterPid . ')',
                'status' => $status->toPayload(),
            ];
        }
        if ($status->fpmBinary === '' || $status->confPath === '') {
            return [
                'ok' => false,
                'error' => 'php-fpm binary or php-fpm.conf not found',
                'status' => $status->toPayload(),
            ];
        }
        $cmd = escapeshellarg($status->fpmBinary) . ' -y ' . escapeshellarg($status->confPath) . ' -D 2>&1';
        $output = trim((string)shell_exec($cmd));
    } else {
        if (!$status->running || $status->masterPid <= 0) {
            return [
                'ok' => false,
                'error' => 'php-fpm is not running',
                'status' => $status->toPayload(),
            ];
        }
        $output = trim((string)shell_exec(
            typephp_is_windows()
                ? 'taskkill /PID ' . $status->masterPid . ' /T /F 2>&1'
                : 'kill -TERM ' . $status->masterPid . ' 2>&1'
        ));
    }
    $after = std::map<string, int>();
    typephp_scan_fpm_processes($after);
    $updated = typephp_probe_fpm($install, $after, true);
    typephp_cache_clear_dynamic();
    return [
        'ok' => $start ? $updated->running : !$updated->running,
        'action' => $start ? 'start' : 'stop',
        'output' => $output,
        'status' => $updated->toPayload(),
    ];
}

/** Set one directive in a whitelisted php-fpm.conf or pool conf file. */
function typephp_action_fpm_config_set(PhpInstallation $install, array $payload): array
{
    $file = isset($payload['file']) ? (string)$payload['file'] : '';
    $key = isset($payload['key']) ? (string)$payload['key'] : '';
    $value = isset($payload['value']) ? (string)$payload['value'] : '';
    $allowed = false;
    foreach (typephp_fpm_config_files($install) as $candidate) {
        if ((string)$candidate === $file) {
            $allowed = true;
            break;
        }
    }
    if (!$allowed || !typephp_set_fpm_directive($file, $key, $value)) {
        return ['ok' => false, 'error' => 'invalid FPM config file, key or value'];
    }
    $entries = std::vector<FpmConfigEntry>();
    typephp_scan_fpm_config($install, $entries);
    $items = [];
    foreach ($entries as $entry) {
        $items[] = $entry->toPayload();
    }
    typephp_cache_clear_dynamic();
    return [
        'ok' => true,
        'key' => $key,
        'value' => $value,
        'file' => $file,
        'items' => $items,
    ];
}
