<?php

/** True when the AOT binary was built for macOS. */
function typephp_is_macos(): bool
{
    return PHP_OS_FAMILY === 'Darwin';
}

/**
 * Wrap a shell command with a hard timeout. Linux uses GNU `timeout`; stock
 * macOS has neither `timeout` nor `gtimeout`, so use a Perl process-group
 * guard that kills the whole command tree (including grandchildren holding
 * stdout open) instead of leaving the GUI main thread blocked forever.
 */
function typephp_timeout_cmd(string $duration, string $command): string
{
    if (!typephp_is_macos()) {
        return 'timeout ' . $duration . ' ' . $command;
    }
    $seconds = (int)rtrim($duration, 's');
    if ($seconds < 1) {
        $seconds = 10;
    }
    $guard = 'my $t=shift; my $c=shift; my $pid=fork(); '
        . 'if(!$pid){setsid(); exec "/bin/sh","-c",$c; exit 127;} '
        . '$SIG{ALRM}=sub{kill "TERM",-$pid; sleep 1; kill "KILL",-$pid; exit 124}; '
        . 'alarm $t; waitpid($pid,0); alarm 0; exit($?>>8);';
    return '/usr/bin/perl -MPOSIX=setsid -e ' . escapeshellarg($guard)
        . ' ' . $seconds . ' ' . escapeshellarg($command);
}

/** Non-interactive Homebrew env: never trigger auto-update or analytics on GUI IPC. */
function typephp_brew_env(): string
{
    return 'HOMEBREW_NO_AUTO_UPDATE=1 HOMEBREW_NO_INSTALL_CLEANUP=1 HOMEBREW_NO_ANALYTICS=1 ';
}

/** Locate brew even when the GUI was launched with a minimal PATH. */
function typephp_brew_binary(): string
{
    $bin = trim((string)shell_exec('command -v brew 2>/dev/null'));
    if ($bin !== '') {
        return $bin;
    }
    $candidates = ['/opt/homebrew/bin/brew', '/usr/local/bin/brew'];
    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            return $candidate;
        }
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
