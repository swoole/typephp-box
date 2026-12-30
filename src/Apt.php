<?php

/** Parse `brew outdated --formula` output text into updatable rows. */
function typephp_parse_brew_outdated(string $out): array
{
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

/** Parse `brew outdated --formula` output into updatable rows on macOS. */
function typephp_brew_outdated(): array
{
    $bin = typephp_brew_binary();
    if ($bin === '') {
        return [];
    }
    $out = typephp_shell_exec(
        typephp_timeout_cmd('20s', typephp_brew_env() . escapeshellarg($bin) . ' outdated --formula 2>/dev/null')
    );
    return typephp_parse_brew_outdated($out);
}

/** Parse `brew list --formula --versions` output text. */
function typephp_parse_brew_installed(string $out, string $bin): array
{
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

/** Parse `brew list --formula --versions` output on macOS. */
function typephp_brew_installed(): array
{
    $bin = typephp_brew_binary();
    if ($bin === '') {
        return ['binary' => '', 'total' => 0, 'packages' => []];
    }
    $out = typephp_shell_exec(
        typephp_timeout_cmd('15s', typephp_brew_env() . escapeshellarg($bin) . ' list --formula --versions 2>/dev/null')
    );
    return typephp_parse_brew_installed($out, $bin);
}

/** Parse `dpkg -l` output text into installed package rows. */
function typephp_parse_dpkg_installed(string $out): array
{
    $installed = 0;
    $packages = [];
    foreach (explode("\n", $out) as $line) {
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
    return ['total' => $installed, 'packages' => $packages];
}

/** Parse `apt list --upgradable` output text into structured rows. */
function typephp_parse_apt_upgradable(string $out): array
{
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

/** Parse `apt list --upgradable` command output. */
function typephp_apt_upgradable(): array
{
    $out = typephp_shell_exec(typephp_timeout_cmd('20s', 'apt list --upgradable 2>&1'));
    return typephp_parse_apt_upgradable($out);
}

/** Parse Windows registry uninstall entries into installed program rows. */
function typephp_parse_win_installed(string $out): array
{
    $packages = [];
    $seen = [];
    foreach (explode("\n", $out) as $line) {
        $line = trim((string)$line);
        if ($line === '') {
            continue;
        }
        $cols = explode('|', $line);
        $name = trim(isset($cols[0]) ? $cols[0] : '');
        if ($name === '' || isset($seen[$name])) {
            continue;
        }
        $seen[$name] = 1;
        $packages[] = [
            'name' => $name,
            'version' => trim(isset($cols[1]) ? $cols[1] : ''),
            'description' => trim(isset($cols[2]) ? $cols[2] : ''),
        ];
    }
    return ['total' => count($packages), 'packages' => $packages];
}

/** Parse `winget upgrade` table output into upgradable rows. */
function typephp_parse_winget_upgradable(string $out): array
{
    $items = [];
    foreach (explode("\n", $out) as $line) {
        $line = trim((string)$line);
        if ($line === '' || strpos($line, '---') === 0 || strpos($line, 'Name ') === 0
            || strpos(strtolower($line), 'no available upgrades') !== false) {
            continue;
        }
        $fields = typephp_split_fields($line);
        if (count($fields) < 4) {
            continue;
        }
        $items[] = [
            'name' => $fields[0],
            'installed' => $fields[2],
            'candidate' => $fields[3],
            'suite' => 'winget',
        ];
    }
    return $items;
}

/** PowerShell script dumping installed programs from Windows uninstall registry keys. */
function typephp_win_installed_ps(): string
{
    return '$keys=@('
        . "'HKLM:\\SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\Uninstall\\*',"
        . "'HKLM:\\SOFTWARE\\WOW6432Node\\Microsoft\\Windows\\CurrentVersion\\Uninstall\\*',"
        . "'HKCU:\\SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\Uninstall\\*'); "
        . 'Get-ItemProperty $keys -ErrorAction SilentlyContinue | '
        . 'Where-Object {$_.DisplayName -and -not $_.SystemComponent} | '
        . 'ForEach-Object { $_.DisplayName + "|" + $_.DisplayVersion + "|" + $_.Publisher } | '
        . 'Sort-Object -Unique';
}

/** Assemble the package inventory result from raw command outputs.
 *  Shared by the synchronous command and the background async job. */
function typephp_build_apt_result(string $installedOut, string $upgradableOut, string $bin): array
{
    if (typephp_is_windows()) {
        $installed = typephp_parse_win_installed($installedOut);
        return [
            'manager' => 'winget',
            'available' => $bin !== '',
            'apt_binary' => $bin,
            'can_admin' => typephp_is_root(),
            'installed_total' => $installed['total'],
            'packages' => $installed['packages'],
            'upgradable' => typephp_parse_winget_upgradable($upgradableOut),
        ];
    }
    if (typephp_is_macos()) {
        $brew = typephp_parse_brew_installed($installedOut, $bin);
        return [
            'manager' => 'brew',
            'available' => $bin !== '',
            'apt_binary' => $bin,
            'can_admin' => true,
            'installed_total' => $brew['total'],
            'packages' => $brew['packages'],
            'upgradable' => typephp_parse_brew_outdated($upgradableOut),
        ];
    }
    $apt = typephp_cmd_available('apt-get');
    $dpkg = typephp_cmd_available('dpkg');
    $installed = $dpkg !== '' ? typephp_parse_dpkg_installed($installedOut) : ['total' => 0, 'packages' => []];
    $upgradable = $apt !== '' ? typephp_parse_apt_upgradable($upgradableOut) : [];
    return [
        'manager' => 'apt',
        'available' => $apt !== '' && $dpkg !== '',
        'apt_binary' => $apt,
        'can_admin' => typephp_has_sudo(),
        'installed_total' => $installed['total'],
        'packages' => $installed['packages'],
        'upgradable' => $upgradable,
    ];
}

function typephp_cmd_apt(array $payload): array
{
    $cached = typephp_cache_get('apt', typephp_cache_force($payload) ? -1 : 60);
    if (count($cached) > 0) {
        return $cached;
    }
    if (typephp_is_windows()) {
        $bin = typephp_cmd_available('winget');
        $installedOut = (string)preg_replace('/\r/', '', typephp_ps_run(typephp_win_installed_ps()));
        $upgradableOut = '';
        if ($bin !== '') {
            $upgradableOut = trim(typephp_shell_exec(
                typephp_timeout_cmd('20s', escapeshellarg($bin) . ' upgrade --accept-source-agreements 2>&1')
            ));
        }
        $result = typephp_build_apt_result($installedOut, $upgradableOut, $bin);
        typephp_cache_set('apt', $result);
        return $result;
    }
    if (typephp_is_macos()) {
        $bin = typephp_brew_binary();
        $installedOut = '';
        $upgradableOut = '';
        if ($bin !== '') {
            $installedOut = typephp_inventory_output(
                typephp_timeout_cmd('15s', typephp_brew_env() . escapeshellarg($bin) . ' list --formula --versions 2>/dev/null')
            );
            $upgradableOut = typephp_inventory_output(
                typephp_timeout_cmd('20s', typephp_brew_env() . escapeshellarg($bin) . ' outdated --formula 2>/dev/null')
            );
        }
        $result = typephp_build_apt_result($installedOut, $upgradableOut, $bin);
        typephp_cache_set('apt', $result);
        return $result;
    }
    $dpkg = trim(typephp_shell_exec('command -v dpkg 2>/dev/null'));
    $apt = trim(typephp_shell_exec('command -v apt-get 2>/dev/null'));
    $installedOut = $dpkg !== ''
        ? typephp_inventory_output(typephp_timeout_cmd('15s', escapeshellarg($dpkg) . ' -l 2>/dev/null'))
        : '';
    typephp_job_checkpoint(55);
    $upgradableOut = $apt !== ''
        ? typephp_inventory_output(typephp_timeout_cmd('20s', 'apt list --upgradable 2>&1'))
        : '';
    $result = typephp_build_apt_result($installedOut, $upgradableOut, $dpkg);
    typephp_cache_set('apt', $result);
    return $result;
}

/** Execute an apt-get mutation only when non-interactive root is available. */
function typephp_apt_mutate(array $payload, string $kind): array
{
    $pkg = '';
    if ($kind !== 'update' && $kind !== 'upgrade') {
        $pkg = isset($payload['package']) ? (string)$payload['package'] : '';
        $pattern = (typephp_is_macos() || typephp_is_windows())
            ? '/^[A-Za-z0-9][A-Za-z0-9+@.-]+$/D'
            : '/^[a-z0-9][a-z0-9+.-]+$/D';
        if ($pkg === '' || preg_match($pattern, $pkg) !== 1) {
            return ['ok' => false, 'error' => 'invalid package name'];
        }
    }
    if (typephp_is_macos()) {
        $brew = typephp_brew_binary();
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
        $out = typephp_shell_exec(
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
    if (typephp_is_windows()) {
        $winget = typephp_cmd_available('winget');
        if ($winget === '') {
            return ['ok' => false, 'error' => 'winget 不可用；Windows 包管理当前仅只读展示已安装程序'];
        }
        $cmd = escapeshellarg($winget) . ' ';
        if ($kind === 'update') {
            $cmd .= 'source update --accept-source-agreements';
        } else if ($kind === 'upgrade') {
            $cmd .= 'upgrade --all --accept-source-agreements --accept-package-agreements';
        } else {
            $verb = $kind === 'remove' ? 'uninstall' : 'install';
            $cmd .= $verb . ' --id ' . escapeshellarg($pkg)
                . ' --accept-source-agreements --accept-package-agreements';
        }
        $out = trim(typephp_shell_exec($cmd . ' 2>&1'));
        $ok = strpos(strtolower($out), 'failed') === false
            && strpos(strtolower($out), 'error') === false;
        if ($ok) {
            typephp_cache_clear_dynamic();
        }
        return ['ok' => $ok, 'action' => $kind, 'output' => $out];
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
    $out = typephp_shell_exec(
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
    if (typephp_is_windows()) {
        $winget = typephp_cmd_available('winget');
        if ($winget === '') {
            return ['ok' => false, 'error' => 'winget not found', 'items' => []];
        }
        $out = trim(typephp_shell_exec(
            escapeshellarg($winget) . ' search ' . escapeshellarg($q)
                . ' --accept-source-agreements 2>&1'
        ));
        $items = [];
        foreach (explode("\n", $out) as $line) {
            $line = trim((string)$line);
            if ($line === '' || strpos($line, '---') === 0 || strpos($line, 'Name ') === 0) {
                continue;
            }
            $fields = typephp_split_fields($line);
            if (count($fields) < 3) {
                continue;
            }
            $items[] = ['name' => $fields[0], 'description' => $fields[1] . ' - ' . $fields[2]];
            if (count($items) >= 100) {
                break;
            }
        }
        return ['ok' => true, 'q' => $q, 'items' => $items];
    }
    if (typephp_is_macos()) {
        $brew = typephp_brew_binary();
        if ($brew === '') {
            return ['ok' => false, 'error' => 'brew not found', 'items' => []];
        }
        $out = typephp_shell_exec(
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
    $bin = trim(typephp_shell_exec('command -v apt-cache 2>/dev/null'));
    if ($bin === '') {
        return ['ok' => false, 'error' => 'apt-cache not found', 'items' => []];
    }
    $out = typephp_shell_exec(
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
