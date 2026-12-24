<?php

/** True when the AOT binary was built for macOS. */
function typephp_is_macos(): bool
{
    return PHP_OS_FAMILY === 'Darwin';
}

/**
 * Portable timeout prefix for shell commands. Linux provides GNU `timeout`,
 * macOS may provide `gtimeout` from Homebrew coreutils; otherwise commands
 * are whitelisted internally and run without an external timeout wrapper.
 */
function typephp_timeout_cmd(string $duration): string
{
    if (!typephp_is_macos()) {
        return 'timeout ' . $duration . ' ';
    }
    $cached = typephp_cache_get('mac_gtimeout', 3600);
    if (count($cached) === 0) {
        $bin = trim((string)shell_exec('command -v gtimeout 2>/dev/null'));
        $cached = ['bin' => $bin];
        typephp_cache_set('mac_gtimeout', $cached);
    }
    $bin = isset($cached['bin']) ? (string)$cached['bin'] : '';
    if ($bin !== '') {
        return escapeshellarg($bin) . ' ' . $duration . ' ';
    }
    return '';
}

/** Read a single `sysctl` value on macOS; returns empty string elsewhere. */
function typephp_sysctl_string(string $key): string
{
    if (!typephp_is_macos()) {
        return '';
    }
    return trim((string)shell_exec('sysctl -n ' . escapeshellarg($key) . ' 2>/dev/null'));
}

/** Read one key from `sw_vers -productVersion` / `-productName` on macOS. */
function typephp_sw_vers(string $flag): string
{
    if (!typephp_is_macos()) {
        return '';
    }
    return trim((string)shell_exec('sw_vers ' . $flag . ' 2>/dev/null'));
}
