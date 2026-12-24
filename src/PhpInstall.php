<?php

/** Where a PHP build was discovered. */
#[Native]
enum PhpSource: string
{
    case Opt = 'opt';
    case PhpBrew = 'phpbrew';
    case TypePhp = 'typephp';
    case Brew = 'brew';

    public function label(): string
    {
        return match ($this) {
            self::Opt => '/opt',
            self::PhpBrew => 'phpbrew',
            self::TypePhp => 'typephp',
            self::Brew => 'Homebrew',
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
    $roots[] = '/opt';
    $home = (string)getenv('HOME');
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
    $versionFile = $path . '/include/php/main/php_version.h';
    $configFile = $path . '/include/php/main/php_config.h';
    $phpBin = $path . '/bin/php';
    if (!is_file($versionFile) || !is_file($phpBin)) {
        return null;
    }

    $install = new PhpInstallation();
    $install->name = (string)basename($path);
    $install->path = $path;
    $install->source = $source;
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
        $configured = trim((string)shell_exec(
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
    foreach ($iniCandidates as $ini) {
        if (is_file($ini)) {
            $install->iniPath = $ini;
            break;
        }
    }
    return $install;
}

/** Native container of native class instances, passed by C++ reference to
 *  stay within the caller's GC root. */
function typephp_scan_php_installs(std::vector<PhpInstallation> $installs): void
{
    foreach (typephp_scan_php_roots() as $root) {
        $pattern = typephp_is_macos() && strpos($root, '/Cellar') !== false
            ? $root . '/php-*/*'
            : $root . '/php-*';
        $dirs = glob($pattern);
        if (!is_array($dirs)) {
            continue;
        }
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $install = typephp_probe_php($dir, typephp_php_source($dir));
            if ($install !== null) {
                $installs[] = $install;
            }
        }
    }
}
