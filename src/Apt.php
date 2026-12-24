<?php

/** Parse `brew outdated --formula` output into updatable rows on macOS. */
function typephp_brew_outdated(): array
{
    $bin = trim((string)shell_exec('command -v brew 2>/dev/null'));
    if ($bin === '') {
        return [];
    }
    $out = (string)shell_exec(
        typephp_timeout_cmd('20s', typephp_brew_env() . escapeshellarg($bin) . ' outdated --formula 2>/dev/null')
    );
    $items = [];
    foreach (explode("\n", $out) as $line) {
        $fields = typephp_split_fields(trim((string)$line));
        if (count($fields) < 2) {
            continue;
        }
        $items[] = [
            'name' => $fields[0],
            'installed' => count($fields) >= 3 ? $fields[1] : '',
            'candidate' => count($fields) >= 3 ? $fields[2] : $fields[1],
        ];
    }
    return $items;
}

/** Parse `brew list --formula --versions` output on macOS. */
function typephp_brew_installed(): array
{
    $bin = trim((string)shell_exec('command -v brew 2>/dev/null'));
    if ($bin === '') {
        return ['binary' => '', 'total' => 0, 'packages' => []];
    }
    $out = (string)shell_exec(
        typephp_timeout_cmd('15s', typephp_brew_env() . escapeshellarg($bin) . ' list --formula --versions 2>/dev/null')
    );
    $packages = [];
    foreach (explode("\n", $out) as $line) {
        $fields = typephp_split_fields(trim((string)$line));
        if (count($fields) < 2) {
            continue;
        }
        $packages[] = [
            'name' => $fields[0],
            'version' => $fields[1],
            'description' => typephp_fields_tail($fields, 2),
        ];
    }
    return ['binary' => $bin, 'total' => count($packages), 'packages' => $packages];
}

/** Parse `apt list --upgradable` output into structured rows. */
function typephp_apt_upgradable(): array
{
    $out = (string)shell_exec(typephp_timeout_cmd('20s', 'apt list --upgradable 2>&1'));
    $items = [];
    foreach (explode("\n", $out) as $line) {
        $line = trim((string)$line);
        if (strpos($line, '/') === false || strpos($line, '/') === 0) {
            continue;
        }
        $fields = typephp_split_fields($line);
        if (count($fields) < 3) {
            continue;
        }
        $slash = strpos($fields[0], '/');
        if ($slash === false || $slash === 0) {
            continue;
        }
        $old = '';
        $pos = strpos($line, '[');
        if ($pos !== false) {
            $tail = substr($line, $pos + 1);
            $colon = strpos($tail, ':');
            if ($colon !== false) {
                $old = trim(str_replace(']', '', substr($tail, $colon + 1)));
            }
        }
        $items[] = [
            'name' => substr($fields[0], 0, $slash),
            'suite' => substr($fields[0], $slash + 1),
            'candidate' => $fields[1],
            'installed' => $old,
        ];
    }
    return $items;
}

function typephp_cmd_apt(array $payload): array
{
    $cached = typephp_cache_get('apt', typephp_cache_force($payload) ? -1 : 60);
    if (count($cached) > 0) {
        return $cached;
    }
    if (typephp_is_macos()) {
        $brew = typephp_brew_installed();
        $result = [
            'manager' => 'brew',
            'available' => $brew['binary'] !== '',
            'apt_binary' => $brew['binary'],
            'can_admin' => true,
            'installed_total' => $brew['total'],
            'packages' => $brew['packages'],
            'upgradable' => typephp_brew_outdated(),
        ];
        typephp_cache_set('apt', $result);
        return $result;
    }
    $apt = trim((string)shell_exec('command -v apt-get 2>/dev/null'));
    $dpkg = trim((string)shell_exec('command -v dpkg 2>/dev/null'));
    $installed = 0;
    $packages = [];
    if ($dpkg !== '') {
        $list = (string)shell_exec(typephp_timeout_cmd('15s', escapeshellarg($dpkg) . ' -l 2>/dev/null'));
        foreach (explode("\n", $list) as $line) {
            if (strpos($line, 'ii') !== 0) {
                continue;
            }
            $fields = typephp_split_fields($line);
            if (count($fields) < 3) {
                continue;
            }
            $installed++;
            if (count($packages) < 400) {
                $packages[] = [
                    'name' => $fields[1],
                    'version' => $fields[2],
                    'description' => typephp_fields_tail($fields, 3),
                ];
            }
        }
    }
    $upgradable = $apt !== '' ? typephp_apt_upgradable() : [];
    $result = [
        'manager' => 'apt',
        'available' => $apt !== '' && $dpkg !== '',
        'apt_binary' => $apt,
        'can_admin' => typephp_has_sudo(),
        'installed_total' => $installed,
        'packages' => $packages,
        'upgradable' => $upgradable,
    ];
    typephp_cache_set('apt', $result);
    return $result;
}

/** Execute an apt-get mutation only when non-interactive root is available. */
function typephp_apt_mutate(array $payload, string $kind): array
{
    $pkg = '';
    if ($kind !== 'update' && $kind !== 'upgrade') {
        $pkg = isset($payload['package']) ? (string)$payload['package'] : '';
        $pattern = typephp_is_macos() ? '/^[a-z0-9][a-z0-9+@.-]+$/D' : '/^[a-z0-9][a-z0-9+.-]+$/D';
        if ($pkg === '' || preg_match($pattern, $pkg) !== 1) {
            return ['ok' => false, 'error' => 'invalid package name'];
        }
    }
    if (typephp_is_macos()) {
        $brew = trim((string)shell_exec('command -v brew 2>/dev/null'));
        if ($brew === '') {
            return ['ok' => false, 'error' => 'Homebrew (brew) not found'];
        }
        if ($kind === 'update') {
            $cmd = escapeshellarg($brew) . ' update';
        } else if ($kind === 'upgrade') {
            $cmd = escapeshellarg($brew) . ' upgrade --formula';
        } else {
            $verb = $kind === 'remove' ? 'uninstall' : 'install';
            $cmd = escapeshellarg($brew) . ' ' . $verb . ' --formula ' . escapeshellarg($pkg);
        }
        $out = (string)shell_exec(
            typephp_timeout_cmd('300s', typephp_brew_env() . $cmd . ' 2>&1; echo __APT_EXIT:$?')
        );
        $pos = strpos($out, '__APT_EXIT:');
        $code = 1;
        if ($pos !== false) {
            $code = (int)trim(substr($out, $pos + strlen('__APT_EXIT:')));
            $out = trim(substr($out, 0, $pos));
        }
        if (strlen($out) > 3000) {
            $out = substr($out, strlen($out) - 3000);
        }
        $ok = $code === 0;
        if ($ok) {
            typephp_cache_clear_dynamic();
        }
        return ['ok' => $ok, 'action' => $kind, 'code' => $code, 'output' => $out];
    }
    if (!typephp_has_sudo()) {
        return ['ok' => false, 'error' => '需要 root 权限：当前账户无法免密 sudo，请在终端执行 sudo apt-get 操作'];
    }
    $prefix = typephp_is_root()
        ? 'env DEBIAN_FRONTEND=noninteractive apt-get'
        : 'sudo -n env DEBIAN_FRONTEND=noninteractive apt-get';
    $timeout = 300;
    if ($kind === 'update') {
        $cmd = $prefix . ' update';
        $timeout = 180;
    } else if ($kind === 'upgrade') {
        $cmd = $prefix . ' -y upgrade';
    } else {
        $verb = $kind === 'remove' ? 'remove' : 'install';
        $cmd = $prefix . ' -y ' . $verb . ' -- ' . escapeshellarg($pkg);
    }
    $out = (string)shell_exec(
        typephp_timeout_cmd((string)$timeout . 's', $cmd . ' 2>&1; echo __APT_EXIT:$?')
    );
    $pos = strpos($out, '__APT_EXIT:');
    $code = 1;
    if ($pos !== false) {
        $code = (int)trim(substr($out, $pos + strlen('__APT_EXIT:')));
        $out = trim(substr($out, 0, $pos));
    }
    if (strlen($out) > 3000) {
        $out = substr($out, strlen($out) - 3000);
    }
    $ok = $code === 0;
    if ($ok) {
        typephp_cache_clear_dynamic();
        typephp_cache_set('sudo_available', ['ok' => true]);
    }
    return ['ok' => $ok, 'action' => $kind, 'code' => $code, 'output' => $out];
}

function typephp_apt_search(array $payload): array
{
    $q = isset($payload['q']) ? (string)$payload['q'] : '';
    if (strlen($q) < 2 || preg_match('/^[A-Za-z0-9_.+-]+$/D', $q) !== 1) {
        return ['ok' => false, 'error' => 'invalid search query', 'items' => []];
    }
    if (typephp_is_macos()) {
        $brew = trim((string)shell_exec('command -v brew 2>/dev/null'));
        if ($brew === '') {
            return ['ok' => false, 'error' => 'brew not found', 'items' => []];
        }
        $out = (string)shell_exec(
            typephp_timeout_cmd('15s', typephp_brew_env() . escapeshellarg($brew) . ' search --formula ' . escapeshellarg($q) . ' 2>&1')
        );
        $items = [];
        foreach (explode("\n", $out) as $line) {
            $name = trim((string)$line);
            if ($name === '' || strpos($name, '==>') === 0 || strpos($name, 'Error:') === 0
                || strpos($name, 'Warning:') === 0) {
                continue;
            }
            $items[] = ['name' => $name, 'description' => 'Homebrew formula'];
            if (count($items) >= 100) {
                break;
            }
        }
        return ['ok' => true, 'q' => $q, 'items' => $items];
    }
    $bin = trim((string)shell_exec('command -v apt-cache 2>/dev/null'));
    if ($bin === '') {
        return ['ok' => false, 'error' => 'apt-cache not found', 'items' => []];
    }
    $out = (string)shell_exec(
        typephp_timeout_cmd('15s', escapeshellarg($bin) . ' search --names-only ' . escapeshellarg($q) . ' 2>&1')
    );
    $items = [];
    foreach (explode("\n", $out) as $line) {
        $line = trim((string)$line);
        $dash = strpos($line, ' - ');
        if ($dash === false || $dash === 0) {
            continue;
        }
        $items[] = [
            'name' => substr($line, 0, $dash),
            'description' => substr($line, $dash + 3),
        ];
        if (count($items) >= 100) {
            break;
        }
    }
    return ['ok' => true, 'q' => $q, 'items' => $items];
}
