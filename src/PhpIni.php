<?php

#[Native]
final class IniDirective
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

/** Parse one `key = value` directive (active or commented out). */
function typephp_parse_ini_line(string $line, string &$key, string &$value, bool &$active): bool
{
    $trimmed = trim($line);
    if ($trimmed === '') {
        return false;
    }
    $active = true;
    if ($trimmed[0] === ';' || $trimmed[0] === '#') {
        $trimmed = trim(substr($trimmed, 1));
        $active = false;
    }
    if ($trimmed === '' || $trimmed[0] === '[') {
        return false;
    }
    $eq = strpos($trimmed, '=');
    if ($eq === false) {
        return false;
    }
    $key = trim(substr($trimmed, 0, $eq));
    $value = trim(substr($trimmed, $eq + 1));
    return $key !== '';
}

/** One file snapshot per request. Later definitions replace earlier ones for both PHP and FPM. */
function typephp_config_items(std::vector<string> $files): array
{
    $entries = std::map<string, IniDirective>();
    foreach ($files as $iniFile) {
        typephp_job_checkpoint();
        $lines = explode("\n", (string)file_get_contents($iniFile));
        $lineNo = 0;
        foreach ($lines as $raw) {
            $lineNo++;
            $key = '';
            $value = '';
            $active = false;
            if (!typephp_parse_ini_line((string)$raw, $key, $value, $active)) {
                continue;
            }
            $entry = new IniDirective();
            $entry->key = $key;
            $entry->value = $value;
            $entry->active = $active;
            $entry->source = $iniFile;
            $entry->line = $lineNo;
            $entries[$key] = $entry;
        }
    }
    $items = [];
    foreach ($entries as $entry) {
        $items[] = $entry->toPayload();
    }
    return $items;
}

/** Validate a directive key before writing it to an ini file. */
function typephp_valid_ini_key(string $key): bool
{
    if ($key === '') {
        return false;
    }
    return preg_match('/^[A-Za-z_][A-Za-z0-9_.\-]*$/D', $key) === 1;
}

/** Set one directive in an ini file; comment out duplicate active definitions. */
function typephp_set_php_ini_directive(string $iniFile, string $key, string $value): bool
{
    if ($iniFile === '' || !is_file($iniFile) || !typephp_valid_ini_key($key)) {
        return false;
    }
    if (strpos($value, "\n") !== false || strpos($value, "\r") !== false) {
        return false;
    }
    $content = (string)file_get_contents($iniFile);
    $lines = preg_split('/\r?\n/', $content);
    if (!is_array($lines)) {
        return false;
    }
    $found = false;
    $out = [];
    foreach ($lines as $line) {
        $lineKey = '';
        $lineValue = '';
        $active = false;
        $text = (string)$line;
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
    return file_put_contents($iniFile, implode("\n", $out) . "\n", LOCK_EX) !== false;
}
