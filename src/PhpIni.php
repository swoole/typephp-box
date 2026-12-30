<?php

/** PHP loads later active definitions last. FPM pools keep separate namespaces. */
function typephp_config_items(std::vector<string> $files, bool $fpm = false): array
{
    $items = [];
    foreach ($files as $file) {
        typephp_job_checkpoint();
        $text = @file_get_contents($file);
        if (!is_string($text)) continue;
        $revision = hash('sha256', $text);
        $writable = typephp_config_writable($file);
        $section = '';
        foreach (explode("\n", $text) as $index => $raw) {
            $line = trim((string)$raw);
            if (str_starts_with($line, '[') && strpos($line, ']') !== false) {
                $section = substr($line, 1, (int)strpos($line, ']') - 1);
                continue;
            }
            $key = '';
            $value = '';
            $active = false;
            if (!typephp_parse_ini_line($line, $key, $value, $active)) continue;
            $name = strtolower($key);
            $extension = !$fpm && ($name === 'extension' || $name === 'zend_extension');
            $scope = $fpm ? $file . "\n" . $section : '';
            if (!$fpm && preg_match('/^(PATH|HOST)\s*=/i', $section) === 1) $scope = $section;
            $id = $scope . "\n" . $key;
            if ($extension || $name === 'include' || str_ends_with($key, '[]')) $id .= "\n" . $file . ':' . $index;
            if (!$active && isset($items[$id]) && $items[$id]['active']) continue;
            $items[$id] = [
                'key' => $key, 'value' => $value, 'active' => $active, 'section' => $section,
                'source' => $file, 'line' => $index + 1, 'revision' => $revision,
                'writable' => $writable && !$extension,
            ];
        }
    }
    return array_values($items);
}
