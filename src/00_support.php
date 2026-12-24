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

function typephp_saved_install_path(): string
{
    $file = (string)getenv('HOME') . '/.typephp/flyenv-install';
    if (!is_file($file)) {
        return '';
    }
    $path = trim((string)file_get_contents($file));
    if ($path === '' || $path[0] !== '/' || strpos($path, "\n") !== false || strpos($path, "\r") !== false) {
        return '';
    }
    return $path;
}

function typephp_save_install_path(string $path): bool
{
    if ($path === '' || $path[0] !== '/' || strpos($path, "\n") !== false || strpos($path, "\r") !== false) {
        return false;
    }
    $dir = (string)getenv('HOME') . '/.typephp';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    if (!is_dir($dir)) {
        return false;
    }
    return file_put_contents($dir . '/flyenv-install', $path . "\n", LOCK_EX) !== false;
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
