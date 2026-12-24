<?php

/** One directive discovered in php-fpm.conf or a pool conf. */
#[Native]
final class FpmConfigEntry
{
    public string $key = '';
    public string $value = '';
    public bool $active = false;
    public string $source = '';
    public int $line = 0;

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'key' => $this->key,
            'value' => $this->value,
            'active' => $this->active,
            'source' => $this->source,
            'line' => $this->line,
        ];
    }
}

/** Collect php-fpm.conf, pool conf and include files for one installation. */
function typephp_fpm_config_files(PhpInstallation $install): std::vector<string>
{
    $masters = std::map<string, int>();
    $status = typephp_probe_fpm($install, $masters, false);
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

/** Effective FPM directives for the selected installation (last definition wins). */
function typephp_scan_fpm_config(PhpInstallation $install, std::vector<FpmConfigEntry> $out): void
{
    $entries = std::map<string, FpmConfigEntry>();
    foreach (typephp_fpm_config_files($install) as $rawFile) {
        $file = (string)$rawFile;
        $lines = explode("\n", (string)file_get_contents($file));
        $lineNo = 0;
        foreach ($lines as $raw) {
            $lineNo++;
            $key = '';
            $value = '';
            $active = false;
            if (!typephp_parse_ini_line((string)$raw, $key, $value, $active)) {
                continue;
            }
            $entry = new FpmConfigEntry();
            $entry->key = $key;
            $entry->value = $value;
            $entry->active = $active;
            $entry->source = $file;
            $entry->line = $lineNo;
            $entries[$key] = $entry;
        }
    }
    foreach ($entries as $entry) {
        $out[] = $entry;
    }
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
