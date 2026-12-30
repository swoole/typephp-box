<?php

function typephp_box_dir(): string
{
    $home = typephp_home_dir();
    if ($home === '') throw new RuntimeException('Missing user home directory');
    return $home . '/.typephp/box';
}

/** Publish the complete first-run directory at once. Never change legacy files
 *  or re-import credentials that a Box user has subsequently removed. */
function typephp_box_prepare_data(): bool
{
    $target = typephp_box_dir();
    if (is_dir($target)) return !is_link($target);
    if (file_exists($target) || is_link($target)) return false;
    $base = dirname($target);
    $stage = $base . '/.box-' . bin2hex(random_bytes(8));
    if (!@mkdir($stage, 0700, true)) return false;
    $names = ['settings.json', 'projects.json', 'theme', 'lang', 'install', 'window', 'db-credentials.json'];
    try {
        foreach ($names as $name) {
            $old = $base . '/flyenv-' . $name;
            if (is_link($old) || !is_file($old)) continue;
            $file = $stage . '/' . $name;
            if (!@copy($old, $file) || (!typephp_is_windows() && !@chmod($file, 0600))) {
                return false;
            }
        }
        if (@rename($stage, $target)) return true;
        return is_dir($target) && !is_link($target);
    } finally {
        if (is_dir($stage)) {
            foreach ($names as $name) {
                if (is_file($stage . '/' . $name)) @unlink($stage . '/' . $name);
            }
            @rmdir($stage);
        }
    }
}
