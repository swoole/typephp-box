<?php

/** Collect php-fpm.conf, pool conf and include files for one installation. */
function typephp_fpm_config_files(PhpInstallation $install, FpmStatus $status): std::vector<string>
{
    $files = std::vector<string>();
    $seen = std::map<string, int>();
    $candidates = std::vector<string>();
    if ($status->confPath !== '') {
        $candidates[] = $status->confPath;
    }
    if ($status->poolConfPath !== '') {
        $candidates[] = $status->poolConfPath;
    }
    $globs = [
        $install->path . '/etc/php-fpm.d/*.conf',
        $install->path . '/lib/php-fpm.d/*.conf',
        $install->path . '/etc/php-fpm.conf.d/*.conf',
    ];
    if ($install->source === PhpSource::System) {
        $globs = [$install->path . '/fpm/pool.d/*.conf'];
    }
    foreach ($globs as $pattern) {
        $matches = glob($pattern);
        if (!is_array($matches)) {
            continue;
        }
        foreach ($matches as $match) {
            if (is_file($match)) {
                $candidates[] = (string)$match;
            }
        }
    }
    foreach ($candidates as $file) {
        $path = (string)$file;
        if ($path !== '' && !isset($seen[$path])) {
            $seen[$path] = 1;
            $files[] = $path;
        }
    }
    return $files;
}
