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

function typephp_valid_fpm_key(string $key): bool
{
    if ($key === '') {
        return false;
    }
    return preg_match('/^[A-Za-z_][A-Za-z0-9_.\-\[\]]*$/D', $key) === 1;
}

/** Set one directive in a whitelisted FPM config file, commenting out duplicates. */
function typephp_set_fpm_directive(string $file, string $key, string $value): bool
{
    if ($file === '' || !is_file($file) || !typephp_valid_fpm_key($key)) {
        return false;
    }
    if (strpos($value, "\n") !== false || strpos($value, "\r") !== false) {
        return false;
    }
    $content = (string)file_get_contents($file);
    $lines = preg_split('/\r?\n/', $content);
    if (!is_array($lines)) {
        return false;
    }
    $found = false;
    $out = [];
    foreach ($lines as $rawLine) {
        $lineKey = '';
        $lineValue = '';
        $active = false;
        $text = (string)$rawLine;
        if (typephp_parse_ini_line($text, $lineKey, $lineValue, $active)
            && strcasecmp($lineKey, $key) === 0) {
            if (!$found) {
                $found = true;
                $out[] = $key . ' = ' . $value;
            } else {
                $out[] = ';' . ltrim($text, " \t;");
            }
        } else {
            $out[] = $text;
        }
    }
    if (!$found) {
        if (count($out) > 0 && $out[count($out) - 1] !== '') {
            $out[] = '';
        }
        $out[] = $key . ' = ' . $value;
    }
    return file_put_contents($file, implode("\n", $out) . "\n", LOCK_EX) !== false;
}
