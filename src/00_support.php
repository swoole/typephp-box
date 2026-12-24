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

function typephp_cmd_install_target(std::vector<PhpInstallation> $installs, array $payload): ?PhpInstallation
{
    $path = isset($payload['path']) ? (string)$payload['path'] : '';
    if ($path !== '') {
        return typephp_find_install($installs, $path);
    }
    return count($installs) > 0 ? $installs[0] : null;
}
