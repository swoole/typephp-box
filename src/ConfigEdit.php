<?php

/** A config editor owns one snapshot of one regular file. */
function typephp_config_backup_path(string $file, string $revision): string
{
    return typephp_box_dir() . '/backups/' . hash('sha256', $file . "\0" . $revision) . '.json';
}

function typephp_config_writable(string $file): bool
{
    if ($file === '' || is_link($file) || !is_file($file) || !is_writable($file)
        || !is_writable(dirname($file))) return false;
    $stat = @stat($file);
    return is_array($stat) && ($stat['nlink'] === 1 || typephp_is_windows());
}

function typephp_config_revision(string $file): string
{
    if ($file === '' || !is_file($file) || !is_readable($file)) return '';
    return (string)@hash_file('sha256', $file);
}

/** Write beside the destination so a failed write never truncates the original. */
function typephp_config_replace(string $file, string $before, string $after, bool $backup): array
{
    if ($before === $after) return ['ok' => true, 'changed' => false];
    if (!typephp_config_writable($file)) return ['ok' => false, 'error' => 'config.readonly'];
    $stat = @stat($file);
    if (!is_array($stat)) return ['ok' => false, 'error' => 'config.readonly'];
    $tmp = (string)@tempnam(dirname($file), '.box-');
    if ($tmp === '') return ['ok' => false, 'error' => 'config.write_failed'];
    $revision = hash('sha256', $after);
    $nextBackup = typephp_config_backup_path($file, $revision);
    $pending = false;
    try {
        if (realpath(dirname($tmp)) !== realpath(dirname($file))
            || @file_put_contents($tmp, $after, LOCK_EX) !== strlen($after)) {
            return ['ok' => false, 'error' => 'config.write_failed'];
        }
        if (!typephp_is_windows() && (@fileowner($tmp) !== $stat['uid']
            || (@filegroup($tmp) !== $stat['gid'] && !@chgrp($tmp, $stat['gid']))
            || !@chmod($tmp, $stat['mode'] & 0777))) {
            return ['ok' => false, 'error' => 'config.readonly'];
        }
        // Keep the last successful undo until replacement has actually succeeded.
        if ($backup) {
            if (!typephp_write_json($nextBackup, [
                'file' => $file, 'original' => base64_encode($before), 'revision' => $revision,
            ])) return ['ok' => false, 'error' => 'config.backup_failed'];
            $pending = true;
        }
        clearstatcache(true, $file);
        $latest = @stat($file);
        if (!is_array($latest) || $latest['dev'] !== $stat['dev'] || $latest['ino'] !== $stat['ino']
            || $latest['mode'] !== $stat['mode'] || !typephp_config_writable($file)
            || @file_get_contents($file) !== $before) {
            return ['ok' => false, 'error' => 'config.changed'];
        }
        if (!@rename($tmp, $file)) return ['ok' => false, 'error' => 'config.write_failed'];
        $pending = false;
        if ($backup) @unlink(typephp_config_backup_path($file, hash('sha256', $before)));
        return ['ok' => true, 'changed' => true, 'file' => $file, 'revision' => $revision];
    } finally {
        if ($pending) @unlink($nextBackup);
        if (is_file($tmp)) @unlink($tmp);
    }
}

function typephp_config_restore(string $file, string $revision): array
{
    $path = typephp_config_backup_path($file, $revision);
    $entry = json_decode((string)@file_get_contents($path), true);
    $current = @file_get_contents($file);
    if (!is_array($entry) || ($entry['file'] ?? '') !== $file || !is_string($current)
        || $revision !== hash('sha256', $current) || ($entry['revision'] ?? '') !== $revision) {
        return ['ok' => false, 'error' => 'config.changed'];
    }
    $original = base64_decode((string)($entry['original'] ?? ''), true);
    if (!is_string($original) || !isset($entry['original'])) return ['ok' => false, 'error' => 'config.backup_failed'];
    $result = typephp_config_replace($file, $current, $original, false);
    if ($result['ok']) @unlink($path);
    return $result;
}

/** Keep semicolons inside quoted values and preserve a trailing comment verbatim. */
function typephp_config_comment(string $value): string
{
    $quote = '';
    for ($i = 0; $i < strlen($value); $i++) {
        $ch = $value[$i];
        if ($quote !== '') {
            if ($ch === '\\') $i++;
            elseif ($ch === $quote) $quote = '';
        } elseif ($ch === '"' || $ch === "'") {
            $quote = $ch;
        } elseif ($ch === ';') {
            return substr($value, strlen(rtrim(substr($value, 0, $i))));
        }
    }
    // A single-line editor must never introduce an unterminated string.
    return $quote === '' ? '' : "\0";
}

function typephp_parse_ini_line(string $line, string &$key, string &$value, bool &$active): bool
{
    $text = trim($line);
    if ($text === '') return false;
    $active = $text[0] !== ';' && $text[0] !== '#';
    if (!$active) $text = ltrim(substr($text, 1));
    $eq = strpos($text, '=');
    if ($eq === false) return false;
    $key = trim(substr($text, 0, $eq));
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*(?:\[[A-Za-z0-9_.-]*\])?$/D', $key) !== 1) return false;
    $raw = substr($text, $eq + 1);
    $comment = typephp_config_comment($raw);
    if ($comment === "\0") return false;
    $value = trim(substr($raw, 0, strlen($raw) - strlen($comment)));
    return true;
}

function typephp_config_edit(string $file, array $payload, bool $fpm): array
{
    $content = @file_get_contents($file);
    if (!is_string($content) || ($payload['revision'] ?? '') !== hash('sha256', $content)) {
        return ['ok' => false, 'error' => 'config.changed'];
    }
    $lines = explode("\n", $content);
    $index = (int)($payload['line'] ?? 0) - 1;
    $key = '';
    $old = '';
    $active = false;
    $value = $payload['value'] ?? null;
    if (!isset($lines[$index]) || !typephp_parse_ini_line($lines[$index], $key, $old, $active)
        || $key !== ($payload['key'] ?? '') || !is_string($value)
        || strpbrk($value, "\r\n\0") !== false || typephp_config_comment($value) !== ''
        || (!$fpm && in_array(strtolower($key), ['extension', 'zend_extension'], true))) {
        return ['ok' => false, 'error' => 'config.invalid'];
    }
    $raw = (string)$lines[$index];
    $text = rtrim($raw, "\r");
    $pos = (int)strpos($text, '=');
    $indent = substr($text, 0, strlen($text) - strlen(ltrim($text)));
    $lines[$index] = $indent . $key . ' = ' . $value . typephp_config_comment(substr($text, $pos + 1))
        . substr($raw, strlen($text));
    return typephp_config_replace($file, $content, implode("\n", $lines), true);
}

/** Match the actual module, including quoted paths, Windows DLLs and Zend directives. */
function typephp_extension_id(string $value): string
{
    $name = basename(str_replace('\\', '/', trim($value, " \t\"'")));
    if (str_ends_with(strtolower($name), '.dll')) {
        return (string)preg_replace('/^php_/i', '', substr($name, 0, -4));
    }
    return (string)preg_replace('/\.so$/i', '', $name);
}

function typephp_extension_declarations(string $text): array
{
    $rows = [];
    foreach (explode("\n", $text) as $line => $raw) {
        $key = '';
        $value = '';
        $active = false;
        if (!typephp_parse_ini_line($raw, $key, $value, $active)) continue;
        $key = strtolower($key);
        if ($key !== 'extension' && $key !== 'zend_extension') continue;
        $rows[] = ['line' => $line, 'name' => typephp_extension_id($value),
            'zend' => $key === 'zend_extension', 'active' => $active];
    }
    return $rows;
}

function typephp_extension_edit(string $file, string $name, bool $enable, string $revision): array
{
    $text = @file_get_contents($file);
    if (!is_string($text) || hash('sha256', $text) !== $revision) {
        return ['ok' => false, 'error' => 'config.changed'];
    }
    $lines = explode("\n", $text);
    $found = false;
    foreach (typephp_extension_declarations($text) as $row) {
        if ($row['name'] !== $name || $row['active'] === $enable) continue;
        $i = $row['line'];
        $lines[$i] = $enable ? preg_replace('/^([ \t]*)[;#]/', '$1', $lines[$i]) : ';' . $lines[$i];
        $found = true;
        if ($enable) break;
    }
    $after = implode("\n", $lines);
    if (!$found) {
        if (!$enable || preg_match('/^[a-zA-Z0-9_-]+$/D', $name) !== 1) {
            return ['ok' => false, 'error' => 'config.invalid'];
        }
        $newline = strpos($text, "\r\n") !== false ? "\r\n" : "\n";
        if ($text !== '' && !str_ends_with($text, "\n")) $after .= $newline;
        $directive = in_array($name, ['opcache', 'xdebug'], true) ? 'zend_extension' : 'extension';
        $after .= $directive . '=' . $name . $newline;
    }
    return typephp_config_replace($file, $text, $after, true);
}
