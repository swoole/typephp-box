<?php

/** Native-container helpers shared by commands and actions. */
function typephp_find_install(std::vector<PhpInstallation> $installs, string $path): ?PhpInstallation
{
    foreach ($installs as $install) {
        if ($install->path === $path) {
            return $install;
        }
    }
    return null;
}

function typephp_known_php(string $path): bool
{
    $installs = typephp_scan_php_installs();
    return typephp_find_install($installs, $path) !== null;
}

function typephp_saved_install_path(): string
{
    $file = typephp_box_dir() . '/install';
    if (!is_file($file)) {
        return '';
    }
    $path = trim((string)file_get_contents($file));
    if (!typephp_is_absolute_path($path) || strpos($path, "\n") !== false || strpos($path, "\r") !== false) {
        return '';
    }
    return $path;
}

function typephp_save_install_path(string $path): bool
{
    if (!typephp_is_absolute_path($path) || strpos($path, "\n") !== false || strpos($path, "\r") !== false) {
        return false;
    }
    $dir = typephp_box_dir();
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    if (!is_dir($dir)) {
        return false;
    }
    return file_put_contents($dir . '/install', $path . "\n", LOCK_EX) !== false;
}

function typephp_cmd_install_target(std::vector<PhpInstallation> $installs, array $payload): ?PhpInstallation
{
    $path = isset($payload['path']) ? (string)$payload['path'] : '';
    if ($path !== '') {
        return typephp_find_install($installs, $path);
    }
    $saved = typephp_saved_install_path();
    if ($saved !== '') {
        $chosen = typephp_find_install($installs, $saved);
        if ($chosen !== null) {
            return $chosen;
        }
    }
    return count($installs) > 0 ? $installs[0] : null;
}

/** Split whitespace-separated CLI columns, ignoring leading status bullets. */
function typephp_split_fields(string $line): array
{
    $fields = [];
    $cur = '';
    $len = strlen($line);
    for ($i = 0; $i < $len; $i++) {
        $ch = $line[$i];
        if ($ch === ' ' || $ch === "\t") {
            if ($cur !== '') {
                $fields[] = $cur;
                $cur = '';
            }
        } else {
            $cur .= $ch;
        }
    }
    if ($cur !== '') {
        $fields[] = $cur;
    }
    return $fields;
}

function typephp_fields_tail(array $fields, int $start): string
{
    $parts = [];
    for ($i = $start; $i < count($fields); $i++) {
        $parts[] = $fields[$i];
    }
    return implode(' ', $parts);
}

function typephp_is_root(): bool
{
    if (typephp_is_selftest()) {
        return false;
    }
    if (typephp_is_windows()) {
        $role = typephp_ps_first_line('([Security.Principal.WindowsPrincipal] '
            . '[Security.Principal.WindowsIdentity]::GetCurrent())'
            . '.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)');
        return $role === 'True';
    }
    return trim(typephp_shell_exec('id -u 2>/dev/null')) === '0';
}

/** Non-interactive sudo check: never let a password prompt block the GUI loop. */
function typephp_has_sudo(): bool
{
    $cached = typephp_cache_get('sudo_available', 60);
    if (count($cached) > 0) {
        return isset($cached['ok']) && $cached['ok'] === true;
    }
    if (typephp_is_windows()) {
        $ok = typephp_is_root();
        typephp_cache_set('sudo_available', ['ok' => $ok]);
        return $ok;
    }
    $ok = typephp_is_root() || trim(typephp_shell_exec(typephp_timeout_cmd('3s', 'sudo -n true 2>&1'))) === '';
    typephp_cache_set('sudo_available', ['ok' => $ok]);
    return $ok;
}
