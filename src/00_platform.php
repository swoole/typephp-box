<?php

/** True when the AOT binary was built for macOS. */
function typephp_is_macos(): bool
{
    return PHP_OS_FAMILY === 'Darwin';
}

/** Replace malformed UTF-8 bytes with '?' so JSON encoding cannot fail on
 *  legacy Windows console or Win32 API output. */
function typephp_utf8_clean(string $text): string
{
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        if (ord($text[$i]) >= 0x80) {
            break;
        }
        if ($i + 1 === $len) {
            return $text;
        }
    }
    $out = '';
    $i = 0;
    while ($i < $len) {
        $b = ord($text[$i]);
        if ($b < 0x80) {
            $out .= $text[$i];
            $i++;
            continue;
        }
        $need = 0;
        $cp = 0;
        if ($b >= 0xC2 && $b <= 0xDF) {
            $need = 1;
            $cp = $b & 0x1F;
        } else if ($b >= 0xE0 && $b <= 0xEF) {
            $need = 2;
            $cp = $b & 0x0F;
        } else if ($b >= 0xF0 && $b <= 0xF4) {
            $need = 3;
            $cp = $b & 0x07;
        } else {
            $out .= '?';
            $i++;
            continue;
        }
        if ($i + $need >= $len) {
            $out .= '?';
            $i++;
            continue;
        }
        $seq = $text[$i];
        $valid = true;
        for ($k = 1; $k <= $need; $k++) {
            $c = ord($text[$i + $k]);
            if (($c & 0xC0) !== 0x80) {
                $valid = false;
                break;
            }
            $cp = ($cp << 6) | ($c & 0x3F);
            $seq .= $text[$i + $k];
        }
        $badRange = ($need === 2 && ($cp < 0x800 || ($cp >= 0xD800 && $cp <= 0xDFFF)))
            || ($need === 3 && ($cp < 0x10000 || $cp > 0x10FFFF));
        if (!$valid || $badRange) {
            $out .= '?';
            $i++;
            continue;
        }
        $out .= $seq;
        $i += $need + 1;
    }
    return $out;
}

/** Recursively clean string values of an array before JSON encoding. */
function typephp_json_clean(array $data): array
{
    $out = [];
    foreach ($data as $key => $value) {
        if (is_array($value)) {
            $out[$key] = typephp_json_clean($value);
        } else if (is_string($value)) {
            $out[$key] = typephp_utf8_clean($value);
        } else {
            $out[$key] = $value;
        }
    }
    return $out;
}

/** True when the AOT binary was built for Windows. */
function typephp_is_windows(): bool
{
    return PHP_OS_FAMILY === 'Windows';
}

/** User home directory across Linux, macOS and Windows GUI environments. */
function typephp_home_dir(): string
{
    $home = (string)getenv('HOME');
    if ($home === '') {
        $home = (string)getenv('USERPROFILE');
    }
    if ($home === '') {
        $drive = (string)getenv('HOMEDRIVE');
        $path = (string)getenv('HOMEPATH');
        if ($drive !== '' && $path !== '') {
            $home = $drive . $path;
        }
    }
    return $home;
}

/** Encode a UTF-8 string as UTF-16LE for PowerShell -EncodedCommand. */
function typephp_utf16le(string $utf8): string
{
    $out = '';
    $len = strlen($utf8);
    $i = 0;
    while ($i < $len) {
        $b = ord($utf8[$i]);
        if ($b < 0x80) {
            $cp = $b;
            $i++;
        } else if (($b & 0xE0) === 0xC0 && $i + 1 < $len) {
            $cp = (($b & 0x1F) << 6) | (ord($utf8[$i + 1]) & 0x3F);
            $i += 2;
        } else if (($b & 0xF0) === 0xE0 && $i + 2 < $len) {
            $cp = (($b & 0x0F) << 12)
                | ((ord($utf8[$i + 1]) & 0x3F) << 6)
                | (ord($utf8[$i + 2]) & 0x3F);
            $i += 3;
        } else if (($b & 0xF8) === 0xF0 && $i + 3 < $len) {
            $cp = (($b & 0x07) << 18)
                | ((ord($utf8[$i + 1]) & 0x3F) << 12)
                | ((ord($utf8[$i + 2]) & 0x3F) << 6)
                | (ord($utf8[$i + 3]) & 0x3F);
            $i += 4;
        } else {
            $cp = 0xFFFD;
            $i++;
        }
        if ($cp <= 0xFFFF) {
            $out .= chr($cp & 0xFF) . chr(($cp >> 8) & 0xFF);
        } else {
            $cp -= 0x10000;
            $hi = 0xD800 + ($cp >> 10);
            $lo = 0xDC00 + ($cp & 0x3FF);
            $out .= chr($hi & 0xFF) . chr(($hi >> 8) & 0xFF)
                . chr($lo & 0xFF) . chr(($lo >> 8) & 0xFF);
        }
    }
    return $out;
}

/** Quote a string as a PowerShell single-quoted literal. */
function typephp_ps_quote(string $value): string
{
    return "'" . str_replace("'", "''", $value) . "'";
}

/** Run a PowerShell script with UTF-8 stdout and no shell quoting ambiguity. */
function typephp_ps_run(string $script): string
{
    $wrapped = '$ProgressPreference="SilentlyContinue";'
        . '[Console]::OutputEncoding=[System.Text.Encoding]::UTF8;' . $script;
    if (typephp_is_windows()) {
        // Run the real PowerShell script in a child with a hard timeout.
        // Start-Job emits CLIXML progress/error records into stdout, which
        // corrupts plain-text parsing; redirecting a child process keeps the
        // output clean.
        $dir = typephp_home_dir() . '/.typephp';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $outFile = $dir . '/flyenv-ps.out';
        $errFile = $dir . '/flyenv-ps.err';
        $scriptFile = $dir . '/flyenv-ps.ps1';
        file_put_contents($scriptFile, "\xFF\xFE" . typephp_utf16le($wrapped));
        $launcher = '$ProgressPreference="SilentlyContinue";'
            . '[Console]::OutputEncoding=[System.Text.Encoding]::UTF8;'
            . '$OutputEncoding=[System.Text.Encoding]::UTF8;'
            . '$p=Start-Process -FilePath "powershell" -ArgumentList '
            . '@("-NoProfile","-NonInteractive","-ExecutionPolicy","Bypass","-File",'
            . typephp_ps_quote($scriptFile) . ') -PassThru -WindowStyle Hidden '
            . '-RedirectStandardOutput ' . typephp_ps_quote($outFile)
            . ' -RedirectStandardError ' . typephp_ps_quote($errFile) . '; '
            . 'if(-not $p.WaitForExit(20000)){$p.Kill()}; '
            . 'if(Test-Path -LiteralPath ' . typephp_ps_quote($outFile) . '){'
            . 'Get-Content -LiteralPath ' . typephp_ps_quote($outFile) . ' -Raw -Encoding UTF8}';
        return (string)shell_exec(
            'powershell -NoProfile -NonInteractive -EncodedCommand '
            . (string)base64_encode(typephp_utf16le($launcher))
        );
    }
    return (string)shell_exec(
        'powershell -NoProfile -NonInteractive -EncodedCommand ' . (string)base64_encode(typephp_utf16le($wrapped))
    );
}

/** Translate POSIX stderr redirection into cmd.exe equivalents. */
function typephp_win_cmd(string $command): string
{
    return str_replace(['2>/dev/null', '/dev/null'], ['2>NUL', 'NUL'], $command);
}

/** True for POSIX absolute paths and Windows drive-rooted paths. */
function typephp_is_absolute_path(string $path): bool
{
    if ($path === '') {
        return false;
    }
    if ($path[0] === '/' || $path[0] === '\\') {
        return true;
    }
    return preg_match('#^[A-Za-z]:[\\\\/]#D', $path) === 1;
}

/** Locate an executable across platforms; returns empty string when missing. */
function typephp_cmd_available(string $name): string
{
    if (preg_match('/^[A-Za-z0-9_.+-]+$/D', $name) !== 1) {
        return '';
    }
    if (typephp_is_windows()) {
        $ps = '$c=@(Get-Command ' . $name . ' -ErrorAction SilentlyContinue | Where-Object {$_.Source}); '
            . 'if($c.Count -gt 0){$c[0].Source}';
        $out = trim((string)preg_replace('/\r/', '', typephp_ps_run($ps)));
        $lines = explode("\n", $out);
        return count($lines) > 0 ? trim((string)$lines[0]) : '';
    }
    return trim((string)shell_exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null'));
}

/** Run a Windows cmd.exe command and capture its real exit code. */
function typephp_win_run_status(string $command): array
{
    $out = (string)shell_exec(
        'cmd /d /v:on /c "' . typephp_win_cmd($command) . ' & echo __TYPEPHP_EXIT:!ERRORLEVEL!"'
    );
    $pos = strpos($out, '__TYPEPHP_EXIT:');
    $code = 1;
    if ($pos !== false) {
        $code = (int)trim(substr($out, $pos + strlen('__TYPEPHP_EXIT:')));
        $out = trim(substr($out, 0, $pos));
    }
    if (strlen($out) > 200000) {
        $out = substr($out, strlen($out) - 200000);
    }
    return ['ok' => $code === 0, 'code' => $code, 'output' => $out];
}

/** Scan Windows processes whose executable name matches a WMI LIKE pattern. */
function typephp_win_process_map(string $nameLike): std::map<string, int>
{
    $map = std::map<string, int>();
    $ps = 'Get-CimInstance Win32_Process -Filter '
        . typephp_ps_quote("Name like '" . $nameLike . "'")
        . ' -ErrorAction SilentlyContinue | '
        . 'ForEach-Object { $_.ProcessId.ToString() + [char]9 + $_.CommandLine }';
    $raw = (string)preg_replace('/\r/', '', typephp_ps_run($ps));
    foreach (explode("\n", $raw) as $line) {
        $line = trim((string)$line);
        if ($line === '') {
            continue;
        }
        $cols = explode("\t", $line);
        if (count($cols) < 2 || preg_match('/^[0-9]+$/D', $cols[0]) !== 1) {
            continue;
        }
        $map[$cols[1]] = (int)$cols[0];
    }
    return $map;
}

/** Read one line of PowerShell output with CRLF normalized. */
function typephp_ps_first_line(string $script): string
{
    $out = trim((string)preg_replace('/\r/', '', typephp_ps_run($script)));
    if ($out === '') {
        return '';
    }
    $lines = explode("\n", $out);
    return trim((string)$lines[0]);
}

/**
 * Wrap a shell command with a hard timeout. Linux uses GNU `timeout`; stock
 * macOS has neither `timeout` nor `gtimeout`, so use a Perl process-group
 * guard that kills the whole command tree (including grandchildren holding
 * stdout open) instead of leaving the GUI main thread blocked forever.
 * Windows keeps synchronous probes short and runs slow inventory work through
 * the detached async job protocol.
 */
function typephp_timeout_cmd(string $duration, string $command): string
{
    if (typephp_is_windows()) {
        $seconds = (int)rtrim($duration, 's');
        if ($seconds < 1) {
            $seconds = 10;
        }
        $dir = typephp_home_dir() . '/.typephp';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        // Per-command files let a detached worker queue several timed commands
        // and avoid clobbering another invocation's command/output files.
        $hash = substr(hash('sha256', $command), 0, 12);
        $cmdFile = $dir . '/flyenv-cmd-' . $hash . '.txt';
        $outFile = $dir . '/flyenv-cmd-' . $hash . '.out';
        $errFile = $dir . '/flyenv-cmd-' . $hash . '.err';
        $psFile = $dir . '/flyenv-timeout-' . $hash . '.ps1';
        file_put_contents($cmdFile, $command);
        $ps = '$ProgressPreference="SilentlyContinue";'
            . '[Console]::OutputEncoding=[System.Text.Encoding]::UTF8;'
            . '$OutputEncoding=[System.Text.Encoding]::UTF8;'
            . '$c=Get-Content -LiteralPath $args[1] -Raw -Encoding UTF8;'
            . '$p=Start-Process -FilePath "cmd.exe" -ArgumentList ("/d /c " + $c) '
            . '-PassThru -WindowStyle Hidden -RedirectStandardOutput $args[2] '
            . '-RedirectStandardError $args[3]; '
            . 'if(-not $p.WaitForExit([int]$args[0]*1000)){'
            . 'taskkill /T /F /PID $p.Id 2>$null | Out-Null}; '
            . 'if(Test-Path -LiteralPath $args[2]){'
            . 'Get-Content -LiteralPath $args[2] -Raw -Encoding UTF8}';
        file_put_contents($psFile, "\xFF\xFE" . typephp_utf16le($ps));
        return 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -File '
            . escapeshellarg($psFile) . ' ' . $seconds . ' '
            . escapeshellarg($cmdFile) . ' ' . escapeshellarg($outFile) . ' '
            . escapeshellarg($errFile);
    }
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
