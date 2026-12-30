<?php

/** Read-only PHP-FPM status of one PHP installation. */
#[Native]
final class FpmStatus
{
    public string $install = '';
    public string $version = '';
    public string $fpmBinary = '';
    public string $confPath = '';
    public string $poolConfPath = '';
    public bool $running = false;
    public bool $ambiguous = false;
    public int $masterPid = 0;
    public string $masterCmd = '';
    public string $configTest = '';

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'install' => $this->install,
            'version' => $this->version,
            'fpm_binary' => $this->fpmBinary,
            'conf_path' => $this->confPath,
            'pool_conf_path' => $this->poolConfPath,
            'running' => $this->running,
            'ambiguous' => $this->ambiguous,
            'master_pid' => $this->masterPid,
            'master_cmd' => $this->masterCmd,
            'config_test' => $this->configTest,
        ];
    }
}

/** Keep duplicate command lines separate. Two masters can overlap during reload. */
function typephp_scan_fpm_processes(): array
{
    $masters = [];
    if (typephp_is_selftest()) {
        return $masters;
    }
    if (typephp_is_windows() || typephp_is_macos()) {
        $raw = typephp_is_windows()
            ? typephp_ps_run('Get-CimInstance Win32_Process -Filter "Name = \'php-fpm.exe\'" | '
                . 'ForEach-Object { $_.ProcessId.ToString() + [char]9 + $_.CommandLine }')
            : typephp_shell_exec('ps -axww -o pid=,command= 2>/dev/null');
        foreach (explode("\n", $raw) as $line) {
            $parts = preg_split('/\s+/', trim((string)$line), 2);
            if (is_array($parts) && count($parts) === 2 && (int)$parts[0] > 1
                && (typephp_is_windows() || strpos($parts[1], 'php-fpm: master process (') === 0)) {
                $masters[(int)$parts[0]] = $parts[1];
            }
        }
        return $masters;
    }
    $dirs = glob('/proc/[0-9]*');
    if (is_array($dirs)) {
        foreach ($dirs as $dir) {
            $file = $dir . '/cmdline';
            if (!is_readable($file)) {
                continue;
            }
            $cmd = trim(str_replace("\0", ' ', (string)@file_get_contents($file)));
            if (strpos($cmd, 'php-fpm: master process (') === 0) {
                $masters[(int)basename($dir)] = $cmd;
            }
        }
    }
    return $masters;
}

/** Resolve symlinks, but never match two missing files or a path prefix. */
function typephp_fpm_same_file(string $left, string $right): bool
{
    if ($left === '' || $right === '') {
        return false;
    }
    $a = (string)realpath($left);
    $b = (string)realpath($right);
    if ($a === '' || $b === '') {
        return false;
    }
    return typephp_is_windows() ? strcasecmp($a, $b) === 0 : $a === $b;
}

function typephp_fpm_matches(string $cmd, string $conf, string $binary): bool
{
    if ($conf === '') {
        return false;
    }
    if (typephp_is_windows()) {
        $parts = [];
        if (preg_match('/^("[^"]+"|\S+)\s+(?:.*\s)?(?:-y\s+|--fpm-config[= ])("[^"]+"|\S+)(?:\s|$)/i', $cmd, $parts) !== 1) {
            return false;
        }
        return typephp_fpm_same_file(trim((string)$parts[1], '"'), $binary)
            && typephp_fpm_same_file(trim((string)$parts[2], '"'), $conf);
    }
    $prefix = 'php-fpm: master process (';
    return strpos($cmd, $prefix) === 0 && substr($cmd, -1) === ')'
        && typephp_fpm_same_file(substr($cmd, strlen($prefix), -1), $conf);
}

function typephp_fpm_same_master(FpmStatus $before, FpmStatus $now): bool
{
    return $before->running && $now->running && !$before->ambiguous && !$now->ambiguous
        && $before->masterPid > 1 && $before->masterPid === $now->masterPid
        && $before->masterCmd === $now->masterCmd && $before->confPath === $now->confPath
        && $before->fpmBinary !== '' && $before->fpmBinary === $now->fpmBinary;
}

/** The dashboard only needs the binary path, not a process snapshot. */
function typephp_fpm_binary(PhpInstallation $install): string
{
    if (preg_match('#^/etc/php/[0-9]+[.][0-9]+$#D', $install->path) === 1) {
        $binary = '/usr/sbin/php-fpm' . basename($install->path);
        return is_file($binary) ? $binary : '';
    }
    $binCandidates = typephp_is_windows()
        ? [$install->path . '/php-fpm.exe', $install->path . '/bin/php-fpm.exe']
        : [$install->path . '/sbin/php-fpm', $install->path . '/bin/php-fpm'];
    foreach ($binCandidates as $bin) {
        if (is_file($bin)) {
            return $bin;
        }
    }
    return '';
}

function typephp_probe_fpm(
    PhpInstallation $install,
    array $masters,
    bool $withDetails
): FpmStatus {
    $status = new FpmStatus();
    $status->install = $install->name;
    $status->version = $install->version;

    $status->fpmBinary = typephp_fpm_binary($install);
    $system = preg_match('#^/etc/php/[0-9]+[.][0-9]+$#D', $install->path) === 1;
    $confCandidates = $system ? [$install->path . '/fpm/php-fpm.conf']
        : [$install->path . '/etc/php-fpm.conf', $install->path . '/lib/php-fpm.conf'];
    foreach ($confCandidates as $conf) {
        if (is_file($conf)) {
            $status->confPath = $conf;
            break;
        }
    }
    $poolConf = $install->path . ($system ? '/fpm/pool.d/www.conf' : '/etc/php-fpm.d/www.conf');
    if (is_file($poolConf)) {
        $status->poolConfPath = $poolConf;
    }

    foreach ($masters as $pid => $cmd) {
        if ((int)$pid <= 1 || !typephp_fpm_matches((string)$cmd, $status->confPath, $status->fpmBinary)) {
            continue;
        }
        if ($status->running) {
            $status->ambiguous = true;
            $status->masterPid = 0;
            $status->masterCmd = '';
            break;
        }
        $status->running = true;
        $status->masterPid = (int)$pid;
        $status->masterCmd = (string)$cmd;
    }

    if ($withDetails && $status->fpmBinary !== '' && $status->confPath !== '') {
        $cmd = escapeshellarg($status->fpmBinary) . ' -t -y ' . escapeshellarg($status->confPath) . ' 2>&1';
        $test = trim(typephp_shell_exec(typephp_timeout_cmd('8s', $cmd)));
        $lines = explode("\n", $test);
        $status->configTest = trim((string)$lines[count($lines) - 1]);
    }
    return $status;
}
