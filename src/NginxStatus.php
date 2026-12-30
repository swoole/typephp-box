<?php

/** Read-only Nginx status of the host. */
#[Native]
final class NginxStatus
{
    public string $binary = '';
    public string $confPath = '';
    public bool $running = false;
    public int $masterPid = 0;
    public string $masterCmd = '';
    public string $configTest = '';

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'binary' => $this->binary,
            'conf_path' => $this->confPath,
            'running' => $this->running,
            'master_pid' => $this->masterPid,
            'master_cmd' => $this->masterCmd,
            'config_test' => $this->configTest,
        ];
    }
}

/** Parse one nginx directive (`error_log`, `access_log`, `include`). */
function typephp_nginx_directive(string $line, string &$key, string &$value): bool
{
    $trimmed = trim($line);
    if ($trimmed === '' || $trimmed[0] === '#') {
        return false;
    }
    $trimmed = rtrim($trimmed, "; \t");
    $parts = preg_split('/\s+/', $trimmed);
    if (!is_array($parts) || count($parts) < 2) {
        return false;
    }
    $key = trim((string)$parts[0]);
    $value = trim((string)$parts[1]);
    return $key === 'error_log' || $key === 'access_log' || $key === 'include';
}

function typephp_scan_nginx_processes(std::map<string, int> $masters): void
{
    if (typephp_is_windows()) {
        foreach (typephp_win_process_map('nginx%') as $cmd => $pid) {
            $masters[(string)$cmd] = $pid;
        }
        return;
    }
    if (typephp_is_macos()) {
        $lines = explode("\n", typephp_shell_exec('ps -axo pid=,command= 2>/dev/null'));
        foreach ($lines as $line) {
            $fields = typephp_split_fields($line);
            if (count($fields) < 3 || preg_match('/^[0-9]+$/D', $fields[0]) !== 1) {
                continue;
            }
            $cmd = typephp_fields_tail($fields, 1);
            if (strpos($cmd, 'nginx: master process') !== false) {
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
        if (strpos($cmd, 'nginx: master process') !== false) {
            $masters[$cmd] = (int)basename($dir);
        }
    }
}

function typephp_probe_nginx(std::map<string, int> $masters, bool $withDetails): NginxStatus
{
    $status = new NginxStatus();
    $binCandidates = typephp_is_windows()
        ? ['C:/nginx/nginx.exe', 'C:/tools/nginx/nginx.exe', 'D:/nginx/nginx.exe', 'C:/Program Files/nginx/nginx.exe']
        : [
            '/usr/sbin/nginx',
            '/usr/local/nginx/sbin/nginx',
            '/usr/local/sbin/nginx',
            '/opt/nginx/sbin/nginx',
            '/opt/homebrew/bin/nginx',
            '/usr/local/bin/nginx',
        ];
    foreach ($binCandidates as $bin) {
        if (is_file($bin)) {
            $status->binary = $bin;
            break;
        }
    }
    $confCandidates = typephp_is_windows()
        ? ['C:/nginx/conf/nginx.conf', 'C:/tools/nginx/conf/nginx.conf', 'D:/nginx/conf/nginx.conf']
        : [
            '/etc/nginx/nginx.conf',
            '/usr/local/nginx/conf/nginx.conf',
            '/opt/nginx/conf/nginx.conf',
            '/opt/homebrew/etc/nginx/nginx.conf',
            '/usr/local/etc/nginx/nginx.conf',
        ];
    foreach ($masters as $cmd => $pid) {
        $status->running = true;
        $status->masterPid = $pid;
        $status->masterCmd = (string)$cmd;
        $pos = strpos((string)$cmd, '-c ');
        if ($pos !== false) {
            $tail = trim(substr((string)$cmd, $pos + 3));
            $args = explode(' ', $tail);
            $candidate = trim((string)$args[0]);
            if ($candidate !== '') {
                array_unshift($confCandidates, $candidate);
            }
        }
        break;
    }
    foreach ($confCandidates as $conf) {
        if (is_file($conf)) {
            $status->confPath = $conf;
            break;
        }
    }
    if ($withDetails && $status->binary !== '' && $status->confPath !== '') {
        $test = trim(typephp_shell_exec(
            escapeshellarg($status->binary) . ' -t -c ' . escapeshellarg($status->confPath) . ' 2>&1'
        ));
        $status->configTest = trim($test);
    }
    return $status;
}
