<?php

/** One discoverable log file for PHP, PHP-FPM or Nginx. */
#[Native]
final class LogSource
{
    public string $id = '';
    public string $category = '';
    public string $label = '';
    public string $path = '';
    public bool $exists = false;
    public int $size = 0;

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'label' => $this->label,
            'path' => $this->path,
            'exists' => $this->exists,
            'size' => $this->size,
        ];
    }
}

function typephp_ini_last_value(string $file, string $key): string
{
    if ($file === '' || !is_file($file)) {
        return '';
    }
    $result = '';
    foreach (explode("\n", (string)file_get_contents($file)) as $line) {
        $k = '';
        $v = '';
        $active = false;
        if (typephp_parse_ini_line((string)$line, $k, $v, $active)
            && $active && strcasecmp($k, $key) === 0) {
            $result = trim($v, "\"'");
        }
    }
    return $result;
}

function typephp_resolve_log_path(string $baseDir, string $path): string
{
    if ($path === '' || typephp_is_absolute_path($path)) {
        return $path;
    }
    return rtrim($baseDir, '/') . '/' . $path;
}

function typephp_add_log_source(
    std::map<string, int> $seen,
    std::vector<LogSource> $out,
    string $id,
    string $category,
    string $label,
    string $path
): void {
    if ($path === '' || isset($seen[$path])) {
        return;
    }
    $seen[$path] = 1;
    $source = new LogSource();
    $source->id = $id;
    $source->category = $category;
    $source->label = $label;
    $source->path = $path;
    $source->exists = is_file($path);
    if ($source->exists) {
        $source->size = (int)filesize($path);
    }
    $out[] = $source;
    for ($n = 1; $n <= 5; $n++) {
        $rotated = $path . '.' . $n;
        if (!is_file($rotated) || isset($seen[$rotated])) {
            continue;
        }
        $seen[$rotated] = 1;
        $older = new LogSource();
        $older->id = $id . '_rotated_' . $n;
        $older->category = $category;
        $older->label = $label . ' .' . $n;
        $older->path = $rotated;
        $older->exists = true;
        $older->size = (int)filesize($rotated);
        $out[] = $older;
    }
}

/** Discover PHP error log and php-fpm error/access/slow logs for one installation. */
function typephp_scan_log_sources(
    std::map<string, int> $seen,
    PhpInstallation $install,
    std::vector<LogSource> $out
): void {
    $iniDir = dirname((string)$install->iniPath);
    $phpError = typephp_ini_last_value($install->iniPath, 'error_log');
    if ($phpError !== '' && strcasecmp($phpError, 'syslog') !== 0) {
        typephp_add_log_source($seen, $out, 'php_error', 'php', 'PHP Error Log',
            typephp_resolve_log_path($iniDir, $phpError));
    }
    typephp_add_log_source($seen, $out, 'php_error', 'php', 'PHP Error Log', $install->path . '/var/log/php_errors.log');
    typephp_add_log_source($seen, $out, 'php_error', 'php', 'PHP Error Log', $install->path . '/logs/error.log');
    if (typephp_is_windows()) {
        typephp_add_log_source($seen, $out, 'php_error', 'php', 'PHP Error Log', $install->path . '/php_errors.log');
        typephp_add_log_source($seen, $out, 'php_error', 'php', 'PHP Error Log', $install->path . '/logs/php_errors.log');
    }

    $fpm = typephp_probe_fpm($install, [], false);
    $confDir = dirname((string)$fpm->confPath);
    $poolDir = dirname((string)$fpm->poolConfPath);
    $fpmError = typephp_ini_last_value($fpm->confPath, 'error_log');
    if ($fpmError !== '' && strcasecmp($fpmError, 'syslog') !== 0) {
        typephp_add_log_source($seen, $out, 'fpm_error', 'fpm', 'PHP-FPM Error Log',
            typephp_resolve_log_path($confDir, $fpmError));
    }
    typephp_add_log_source($seen, $out, 'fpm_error', 'fpm', 'PHP-FPM Error Log', $install->path . '/var/log/php-fpm.log');
    typephp_add_log_source($seen, $out, 'fpm_error', 'fpm', 'PHP-FPM Error Log', $install->path . '/log/php-fpm.log');

    $fpmAccess = typephp_ini_last_value($fpm->poolConfPath, 'access.log');
    if ($fpmAccess !== '') {
        typephp_add_log_source($seen, $out, 'fpm_access', 'fpm', 'PHP-FPM Access Log',
            typephp_resolve_log_path($poolDir, $fpmAccess));
    }
    $fpmSlow = typephp_ini_last_value($fpm->poolConfPath, 'slowlog');
    if ($fpmSlow !== '') {
        typephp_add_log_source($seen, $out, 'fpm_slow', 'fpm', 'PHP-FPM Slow Log',
            typephp_resolve_log_path($poolDir, $fpmSlow));
    }
}

/** Discover nginx error and access logs from nginx.conf and its includes. */
function typephp_scan_nginx_log_sources(
    std::map<string, int> $seen,
    string $mainConf,
    std::vector<LogSource> $out
): void {
    if ($mainConf !== '' && is_file($mainConf)) {
        $configs = std::vector<string>();
        $configs[] = $mainConf;
        $confDir = dirname($mainConf);
        foreach (explode("\n", (string)file_get_contents($mainConf)) as $rawLine) {
            $key = '';
            $value = '';
            if (typephp_nginx_directive((string)$rawLine, $key, $value) && $key === 'include') {
                $includes = glob(typephp_resolve_log_path($confDir, $value));
                if (!is_array($includes)) {
                    continue;
                }
                foreach ($includes as $inc) {
                    if (is_file($inc)) {
                        $configs[] = $inc;
                    }
                }
            }
        }
        foreach ($configs as $configFile) {
            typephp_job_checkpoint();
            $conf = (string)$configFile;
            $dir = dirname($conf);
            foreach (explode("\n", (string)file_get_contents($conf)) as $rawLine) {
                $key = '';
                $value = '';
                if (!typephp_nginx_directive((string)$rawLine, $key, $value)) {
                    continue;
                }
                if ($key === 'error_log') {
                    if (strcasecmp($value, 'syslog') !== 0 && strcasecmp($value, 'stderr') !== 0) {
                        typephp_add_log_source($seen, $out, 'nginx_error', 'nginx', 'Nginx Error Log',
                            typephp_resolve_log_path($dir, $value));
                    }
                } elseif ($key === 'access_log') {
                    if (strcasecmp($value, 'off') !== 0) {
                        typephp_add_log_source($seen, $out, 'nginx_access', 'nginx', 'Nginx Access Log',
                            typephp_resolve_log_path($dir, $value));
                    }
                }
            }
        }
    }
    if (typephp_is_selftest()) return;
    typephp_add_log_source($seen, $out, 'nginx_error', 'nginx', 'Nginx Error Log', '/var/log/nginx/error.log');
    typephp_add_log_source($seen, $out, 'nginx_access', 'nginx', 'Nginx Access Log', '/var/log/nginx/access.log');
    typephp_add_log_source($seen, $out, 'nginx_error', 'nginx', 'Nginx Error Log', '/usr/local/nginx/logs/error.log');
    typephp_add_log_source($seen, $out, 'nginx_access', 'nginx', 'Nginx Access Log', '/usr/local/nginx/logs/access.log');
    if (typephp_is_macos()) {
        typephp_add_log_source($seen, $out, 'nginx_error', 'nginx', 'Nginx Error Log', '/opt/homebrew/var/log/nginx/error.log');
        typephp_add_log_source($seen, $out, 'nginx_access', 'nginx', 'Nginx Access Log', '/opt/homebrew/var/log/nginx/access.log');
        typephp_add_log_source($seen, $out, 'nginx_error', 'nginx', 'Nginx Error Log', '/usr/local/var/log/nginx/error.log');
        typephp_add_log_source($seen, $out, 'nginx_access', 'nginx', 'Nginx Access Log', '/usr/local/var/log/nginx/access.log');
    }
    if (typephp_is_windows()) {
        foreach (['C:/nginx', 'C:/tools/nginx', 'D:/nginx', 'C:/Program Files/nginx'] as $base) {
            typephp_add_log_source($seen, $out, 'nginx_error', 'nginx', 'Nginx Error Log', $base . '/logs/error.log');
            typephp_add_log_source($seen, $out, 'nginx_access', 'nginx', 'Nginx Access Log', $base . '/logs/access.log');
        }
    }
}

#[Native]
function typephp_log_sources(PhpInstallation $install, string $nginxConf): std::vector<LogSource>
{
    $seen = std::map<string, int>();
    $sources = std::vector<LogSource>();
    typephp_scan_log_sources($seen, $install, $sources);
    typephp_scan_nginx_log_sources($seen, $nginxConf, $sources);
    return $sources;
}

/** Read the last N lines of a discovered log file. */
function typephp_read_log_tail(string $path, int $lines): string
{
    $count = $lines < 1 ? 200 : ($lines > 2000 ? 2000 : $lines);
    if ($path === '' || !is_file($path)) {
        return '';
    }
    if (typephp_is_windows()) {
        $ps = 'Get-Content -LiteralPath ' . typephp_ps_quote($path)
            . ' -Tail ' . $count . ' -ErrorAction SilentlyContinue';
        return (string)preg_replace('/\r/', '', typephp_ps_run($ps));
    }
    return typephp_shell_exec('tail -n ' . $count . ' ' . escapeshellarg($path) . ' 2>/dev/null');
}

function typephp_cmd_logs(array $payload): array
{
    if (typephp_is_selftest()) {
        return ['sources' => [], 'content' => ''];
    }
    $selected = isset($payload['source']) ? (string)$payload['source'] : '';
    $category = isset($payload['category']) ? (string)$payload['category'] : '';
    $lines = isset($payload['lines']) ? (int)$payload['lines'] : 200;
    $key = 'logs:' . (string)($payload['path'] ?? '') . ':' . $selected . ':' . (string)$lines . ':' . $category;
    $cached = typephp_cache_get($key, typephp_cache_force($payload) ? -1 : 5);
    if (count($cached) > 0) {
        return $cached;
    }
    $installs = typephp_scan_php_installs();
    $install = typephp_cmd_install_target($installs, $payload);
    if ($install === null) {
        return ['error' => 'PHP installation not found'];
    }
    $nginxMasters = std::map<string, int>();
    typephp_scan_nginx_processes($nginxMasters);
    $nginx = typephp_probe_nginx($nginxMasters, false);
    $sources = typephp_log_sources($install, $nginx->confPath);
    $selectedPath = '';
    $items = [];
    foreach ($sources as $src) {
        $items[] = $src->toPayload();
        if ($selected === '' && $src->exists && $selectedPath === ''
            && ($category === '' || $src->category === $category)) {
            $selectedPath = $src->path;
        } elseif ($selected !== ''
            && ($src->path === $selected || $src->id === $selected)
            && ($src->exists || $selectedPath === '')) {
            $selectedPath = $src->path;
        }
    }
    $result = [
        'install' => $install->name,
        'version' => $install->version,
        'nginx' => $nginx->toPayload(),
        'sources' => $items,
        'selected' => $selectedPath,
        'lines' => $lines,
        'content' => typephp_read_log_tail($selectedPath, $lines),
    ];
    typephp_cache_set($key, $result);
    return $result;
}
