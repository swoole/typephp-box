<?php

/** Where a PHP build was discovered. */
#[Native]
enum PhpSource: string
{
    case System = 'system';
    case Opt = 'opt';
    case PhpBrew = 'phpbrew';
    case TypePhp = 'typephp';
    case Brew = 'brew';
    case Windows = 'windows';

    public function label(): string
    {
        return match ($this) {
            self::System => 'Debian / Ubuntu',
            self::Opt => '/opt',
            self::PhpBrew => 'phpbrew',
            self::TypePhp => 'typephp',
            self::Brew => 'Homebrew',
            self::Windows => 'Windows',
        };
    }
}

/** Strongly typed metadata of one compiled PHP installation. */
#[Native]
final class PhpInstallation
{
    public string $name = '';
    public string $path = '';
    public PhpSource $source = PhpSource::Opt;
    public string $version = '';
    public int $versionId = 0;
    public bool $zts = false;
    public bool $debug = false;
    public bool $embed = false;
    public bool $asan = false;
    public string $phpBinary = '';
    public string $extensionDir = '';
    public string $iniPath = '';
    public int $extensionCount = 0;

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'name' => $this->name,
            'path' => $this->path,
            'source' => $this->source->value,
            'managed' => $this->source !== PhpSource::System,
            'source_label' => $this->source->label(),
            'version' => $this->version,
            'version_id' => $this->versionId,
            'zts' => $this->zts,
            'debug' => $this->debug,
            'embed' => $this->embed,
            'asan' => $this->asan,
            'php_binary' => $this->phpBinary,
            'extension_dir' => $this->extensionDir,
            'ini_path' => $this->iniPath,
            'extension_count' => $this->extensionCount,
        ];
    }
}

/** Scan roots for compiled PHP installations. */
function typephp_scan_php_roots(): std::vector<string>
{
    $roots = std::vector<string>();
    if (typephp_is_windows()) {
        $roots[] = 'C:/';
        $roots[] = 'C:/tools';
        $roots[] = 'C:/Program Files';
        $home = str_replace('\\', '/', typephp_home_dir());
        if ($home !== '') {
            $roots[] = $home;
        }
        $phpHome = str_replace('\\', '/', (string)getenv('PHP_HOME'));
        if ($phpHome !== '') {
            $roots[] = dirname($phpHome);
        }
        return $roots;
    }
    $roots[] = '/opt';
    $home = typephp_home_dir();
    if ($home !== '') {
        $roots[] = $home . '/.phpbrew/php';
        $roots[] = $home . '/.typephp';
    }
    if (typephp_is_macos()) {
        $roots[] = '/opt/homebrew/Cellar';
        $roots[] = '/usr/local/Cellar';
    }
    return $roots;
}

function typephp_php_source(string $path): PhpSource
{
    if (typephp_is_windows()) {
        return PhpSource::Windows;
    }
    if (strpos($path, '/.phpbrew/php/') !== false) {
        return PhpSource::PhpBrew;
    }
    if (strpos($path, '/.typephp/') !== false) {
        return PhpSource::TypePhp;
    }
    if (typephp_is_macos()
        && (strpos($path, '/Cellar/php') !== false || strpos($path, '/opt/php') !== false)) {
        return PhpSource::Brew;
    }
    return PhpSource::Opt;
}

/** Read #define NAME value from a generated PHP header. */
function typephp_read_define(string $file, string $name): string
{
    $content = (string)file_get_contents($file);
    $prefix = '#define ' . $name . ' ';
    $pos = strpos($content, $prefix);
    if ($pos === false) {
        return '';
    }
    $rest = substr($content, $pos + strlen($prefix));
    $end = strpos($rest, "\n");
    $line = $end === false ? $rest : substr($rest, 0, $end);
    return trim(str_replace('"', '', str_replace("'", '', $line)));
}

function typephp_probe_php(string $path, PhpSource $source): ?PhpInstallation
{
    $install = new PhpInstallation();
    $install->name = (string)basename($path);
    $install->path = $path;
    $install->source = $source;

    if (typephp_is_windows()) {
        $phpBin = $path . '/php.exe';
        if (!is_file($phpBin)) {
            return null;
        }
        $versionFile = '';
        foreach ([
            $path . '/SDK/include/main/php_version.h',
            $path . '/include/php/main/php_version.h',
            $path . '/dev/include/php/main/php_version.h',
        ] as $candidate) {
            if (is_file($candidate)) {
                $versionFile = $candidate;
                break;
            }
        }
        if ($versionFile === '' && !is_file($path . '/php.ini-production') && !is_file($path . '/php.ini-development')) {
            return null;
        }
        $install->phpBinary = $phpBin;
        if ($versionFile !== '') {
            $install->version = typephp_read_define($versionFile, 'PHP_VERSION');
            $install->versionId = (int)typephp_read_define($versionFile, 'PHP_VERSION_ID');
        }
        $code = 'echo PHP_VERSION . chr(124) . PHP_VERSION_ID . chr(124) . PHP_ZTS . chr(124) . PHP_DEBUG;';
        $raw = trim(typephp_shell_exec(
            escapeshellarg($phpBin) . ' -n -r ' . escapeshellarg($code) . ' 2>NUL'
        ));
        $parts = explode('|', $raw);
        if (count($parts) >= 4) {
            $install->version = $parts[0];
            $install->versionId = (int)$parts[1];
            $install->zts = $parts[2] === '1';
            $install->debug = $parts[3] === '1';
        } else {
            $install->zts = is_file($path . '/dev/php8ts.lib') || is_file($path . '/SDK/lib/php8ts.lib');
        }
        if ($install->versionId <= 0) return null;
        $install->embed = is_file($path . '/php8embed.lib');
        $extDir = $path . '/ext';
        if (is_dir($extDir)) {
            $install->extensionDir = $extDir;
            $dlls = glob($extDir . '/php_*.dll');
            $install->extensionCount = is_array($dlls) ? count($dlls) : 0;
        }
        $ini = $path . '/php.ini';
        if (is_file($ini)) {
            $install->iniPath = $ini;
        }
        $install->asan = strpos($install->name, 'asan') !== false
            || (strpos($install->name, '-debug') !== false && $install->debug);
        return $install;
    }

    $versionFile = $path . '/include/php/main/php_version.h';
    $configFile = $path . '/include/php/main/php_config.h';
    $phpBin = $path . '/bin/php';
    if (!is_file($versionFile) || !is_file($phpBin)) {
        return null;
    }

    $install->version = typephp_read_define($versionFile, 'PHP_VERSION');
    $install->versionId = (int)typephp_read_define($versionFile, 'PHP_VERSION_ID');
    $install->phpBinary = $phpBin;

    if (is_file($configFile)) {
        $install->zts = typephp_read_define($configFile, 'ZTS') === '1';
        $install->debug = typephp_read_define($configFile, 'ZEND_DEBUG') === '1';
    }
    $install->embed = is_file($path . '/lib/libphp.so') || is_file($path . '/lib/libphp.dylib');
    $install->asan = strpos($install->name, 'asan') !== false
        || (strpos($install->name, '-debug') !== false && $install->debug);

    $phpConfig = $path . '/bin/php-config';
    if (is_file($phpConfig)) {
        $configured = trim(typephp_shell_exec(
            escapeshellarg($phpConfig) . ' --extension-dir 2>/dev/null'
        ));
        if ($configured !== '' && is_dir($configured)) {
            $install->extensionDir = $configured;
        }
    }

    if ($install->extensionDir === '') {
        $best = -1;
        $extDirs = glob($path . '/lib/php/extensions/*');
        if (is_array($extDirs)) {
            foreach ($extDirs as $extDir) {
                if (!is_dir($extDir)) {
                    continue;
                }
                $soFiles = glob($extDir . '/*.so');
                $count = is_array($soFiles) ? count($soFiles) : 0;
                if ($count > $best) {
                    $best = $count;
                    $install->extensionDir = $extDir;
                }
            }
        }
    }
    if ($install->extensionDir !== '') {
        $soFiles = glob($install->extensionDir . '/*.so');
        $install->extensionCount = is_array($soFiles) ? count($soFiles) : 0;
    }

    $iniCandidates = [$path . '/etc/php.ini', $path . '/lib/php.ini'];
    if ($source === PhpSource::Brew && $install->versionId > 0) {
        $prefix = explode('/Cellar/', $path)[0];
        $iniCandidates[] = $prefix . '/etc/php/' . intdiv($install->versionId, 10000)
            . '.' . (intdiv($install->versionId, 100) % 100) . '/php.ini';
    }
    foreach ($iniCandidates as $ini) {
        if (is_file($ini)) {
            $install->iniPath = $ini;
            break;
        }
    }
    return $install;
}

/** Enumerate Windows PHP installation directories from common roots and PATH. */
function typephp_win_scan_php_dirs(): std::vector<string>
{
    $dirs = std::vector<string>();
    $seen = std::map<string, int>();
    foreach (typephp_scan_php_roots() as $root) {
        foreach (['/php-*', '/php*', '/PHP*'] as $suffix) {
            $found = glob($root . $suffix);
            if (!is_array($found)) {
                continue;
            }
            foreach ($found as $dir) {
                $key = strtolower(str_replace('\\', '/', (string)$dir));
                if (isset($seen[$key]) || !is_dir((string)$dir)) {
                    continue;
                }
                $seen[$key] = 1;
                $dirs[] = (string)$dir;
            }
        }
    }
    foreach (explode(';', (string)getenv('PATH')) as $entry) {
        $dir = rtrim(str_replace('\\', '/', trim($entry)), '/');
        if ($dir === '' || !is_file($dir . '/php.exe')) {
            continue;
        }
        foreach ([$dir, dirname($dir)] as $candidate) {
            $key = strtolower($candidate);
            if (!isset($seen[$key]) && is_dir($candidate)) {
                $seen[$key] = 1;
                $dirs[] = $candidate;
            }
        }
    }
    return $dirs;
}

/** Versioned distribution packages keep CLI and FPM configuration trees separate. */
function typephp_system_php(string $dir): ?PhpInstallation
{
    $minor = basename($dir);
    if (preg_match('/^[0-9]+\.[0-9]+$/D', $minor) !== 1) return null;
    $bin = '/usr/bin/php' . $minor;
    if (!is_executable($bin) || !is_dir($dir . '/cli')) return null;
    $code = 'echo PHP_VERSION,"|",PHP_VERSION_ID,"|",PHP_ZTS,"|",PHP_DEBUG,"|",PHP_EXTENSION_DIR;';
    $raw = typephp_shell_exec(typephp_timeout_cmd('3s',
        escapeshellarg($bin) . ' -n -r ' . escapeshellarg($code) . ' 2>/dev/null'));
    $parts = explode('|', trim($raw));
    if (count($parts) !== 5 || !str_starts_with($parts[0], $minor . '.')) return null;
    $install = new PhpInstallation();
    $install->source = PhpSource::System;
    $install->name = 'php' . $minor;
    $install->path = $dir;
    $install->phpBinary = $bin;
    $install->version = $parts[0];
    $install->versionId = (int)$parts[1];
    $install->zts = $parts[2] === '1';
    $install->debug = $parts[3] === '1';
    if (is_dir($parts[4])) {
        $install->extensionDir = $parts[4];
        $files = glob($parts[4] . '/*.so');
        $install->extensionCount = is_array($files) ? count($files) : 0;
    }
    if (is_file($dir . '/cli/php.ini')) $install->iniPath = $dir . '/cli/php.ini';
    return $install;
}

#[Native]
function typephp_scan_php_installs(): std::vector<PhpInstallation>
{
    $installs = std::vector<PhpInstallation>();
    if (typephp_is_selftest()) {
        $fixture = new PhpInstallation();
        $fixture->name = 'php-fixture';
        $fixture->path = typephp_home_dir();
        $fixture->iniPath = $fixture->path . '/php.ini';
        $fixture->extensionDir = $fixture->path . '/ext';
        $installs[] = $fixture;
        return $installs;
    }
    if (typephp_is_windows()) {
        // typephp_win_scan_php_dirs already deduplicates root and PATH candidates.
        $windowsDirs = typephp_win_scan_php_dirs();
        foreach ($windowsDirs as $dir) {
            typephp_job_checkpoint();
            $install = typephp_probe_php($dir, PhpSource::Windows);
            if ($install !== null) {
                $installs[] = $install;
            }
        }
        return $installs;
    }
    foreach (typephp_scan_php_roots() as $root) {
        typephp_job_checkpoint();
        $pattern = typephp_is_macos() && strpos($root, '/Cellar') !== false
            ? $root . '/php*/*'
            : $root . '/php-*';
        $dirs = glob($pattern);
        if (!is_array($dirs)) {
            continue;
        }
        foreach ($dirs as $dir) {
            typephp_job_checkpoint();
            if (strpos($root, '/Cellar') !== false
                && preg_match('/^php(@[0-9.]+)?$/D', basename(dirname($dir))) !== 1) continue;
            if (!is_dir($dir)) {
                continue;
            }
            $install = typephp_probe_php($dir, typephp_php_source($dir));
            if ($install !== null) {
                $installs[] = $install;
            }
        }
    }
    if (PHP_OS_FAMILY === 'Linux') {
        $systemDirs = glob('/etc/php/*');
        if (is_array($systemDirs)) {
            foreach ($systemDirs as $dir) {
                typephp_job_checkpoint();
                $system = typephp_system_php((string)$dir);
                if ($system !== null) $installs[] = $system;
            }
        }
    }
    return $installs;
}
