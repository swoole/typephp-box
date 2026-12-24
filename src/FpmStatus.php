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
            'master_pid' => $this->masterPid,
            'master_cmd' => $this->masterCmd,
            'config_test' => $this->configTest,
        ];
    }
}

function typephp_scan_fpm_processes(std::map<string, int> $masters): void
{
    if (typephp_is_windows()) {
        foreach (typephp_win_process_map('php-fpm%') as $cmd => $pid) {
            $masters[(string)$cmd] = $pid;
        }
        return;
    }
    if (typephp_is_macos()) {
        $lines = explode("\n", (string)shell_exec('ps -axo pid=,command= 2>/dev/null'));
        foreach ($lines as $line) {
            $fields = typephp_split_fields($line);
            if (count($fields) < 3 || preg_match('/^[0-9]+$/D', $fields[0]) !== 1) {
                continue;
            }
            $cmd = typephp_fields_tail($fields, 1);
            if (strpos($cmd, 'php-fpm: master process') !== false) {
                $masters[$cmd] = (int)$fields[0];
            }
        }
        return;
    }
    $dirs = glob('/proc/[0-9]*');
    if (!is_array($dirs)) {
        return;
    }
    foreach ($dirs as $dir) {
        $cmdFile = $dir . '/cmdline';
        if (!is_readable($cmdFile)) {
            continue;
        }
        $cmd = trim(str_replace("\0", ' ', (string)file_get_contents($cmdFile)));
        if (strpos($cmd, 'php-fpm: master process') !== false) {
            $masters[$cmd] = (int)basename($dir);
        }
    }
}

function typephp_probe_fpm(
    PhpInstallation $install,
    std::map<string, int> $masters,
    bool $withDetails
): FpmStatus {
    $status = new FpmStatus();
    $status->install = $install->name;
    $status->version = $install->version;

    $binCandidates = [$install->path . '/sbin/php-fpm', $install->path . '/bin/php-fpm'];
    foreach ($binCandidates as $bin) {
        if (is_file($bin)) {
            $status->fpmBinary = $bin;
            break;
        }
    }
    $confCandidates = [$install->path . '/etc/php-fpm.conf', $install->path . '/lib/php-fpm.conf'];
    foreach ($confCandidates as $conf) {
        if (is_file($conf)) {
            $status->confPath = $conf;
            break;
        }
    }
    $poolConf = $install->path . '/etc/php-fpm.d/www.conf';
    if (is_file($poolConf)) {
        $status->poolConfPath = $poolConf;
    }

    foreach ($masters as $cmd => $pid) {
        if (strpos((string)$cmd, $install->path) !== false) {
            $status->running = true;
            $status->masterPid = $pid;
            $status->masterCmd = (string)$cmd;
            break;
        }
    }

    if ($withDetails && $status->fpmBinary !== '' && $status->confPath !== '') {
        $test = trim((string)shell_exec(
            escapeshellarg($status->fpmBinary) . ' -t -y ' . escapeshellarg($status->confPath) . ' 2>&1'
        ));
        $lines = explode("\n", $test);
        $status->configTest = trim((string)$lines[count($lines) - 1]);
    }
    return $status;
}
