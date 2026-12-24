<?php

/** One discovered libphp / libphpx shared library. */
#[Native]
final class RuntimeLibEntry
{
    public string $name = '';
    public string $kind = 'php';
    public string $version = '';
    public string $path = '';
    public int $size = 0;
    public string $source = '';
    public bool $current = false;

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'name' => $this->name,
            'kind' => $this->kind,
            'version' => $this->version,
            'path' => $this->path,
            'size' => $this->size,
            'source' => $this->source,
            'current' => $this->current,
        ];
    }
}

function typephp_add_runtime_lib(
    std::map<string, int> $seen,
    std::vector<RuntimeLibEntry> $out,
    string $path,
    string $kind,
    string $version,
    string $source,
    bool $current
): void {
    $canonical = (string)realpath($path);
    if ($canonical === '' || !is_file($canonical) || isset($seen[$canonical])) {
        return;
    }
    $seen[$canonical] = 1;
    $entry = new RuntimeLibEntry();
    $entry->name = (string)basename($canonical);
    $entry->kind = $kind;
    $entry->version = $version;
    $entry->path = $canonical;
    $entry->size = (int)filesize($canonical);
    $entry->source = $source;
    $entry->current = $current;
    $out[] = $entry;
}

/** Discover libphp.so / libphpx.so from installs, PHPX_HOME and LD_LIBRARY_PATH. */
function typephp_scan_runtime_libs(
    std::vector<PhpInstallation> $installs,
    std::vector<RuntimeLibEntry> $out
): void {
    $seen = std::map<string, int>();
    $currentVersion = (string)PHP_VERSION;
    foreach ($installs as $install) {
        $candidates = typephp_is_windows()
            ? [$install->path . '/php8embed.lib', $install->path . '/dev/php8ts.lib', $install->path . '/php8ts.dll']
            : [$install->path . '/lib/libphp.so', $install->path . '/lib/libphp.dylib'];
        foreach ($candidates as $lib) {
            typephp_add_runtime_lib(
                $seen, $out, $lib, 'php', $install->version,
                'PHP install: ' . $install->name, $install->version === $currentVersion
            );
        }
    }

    $phpxHome = str_replace('\\', '/', (string)getenv('PHPX_HOME'));
    $home = str_replace('\\', '/', typephp_home_dir());
    $bases = std::vector<string>();
    if ($phpxHome !== '') {
        $bases[] = $phpxHome;
    }
    if ($home !== '') {
        $bases[] = $home . '/.typephp';
    }
    $bases[] = '/usr/local';
    foreach ($bases as $base) {
        $source = $base === $phpxHome ? 'PHPX_HOME' : $base;
        $candidates = typephp_is_windows()
            ? [$base . '/phpx.lib', $base . '/phpx.dll', $base . '/build-msvc/phpx.lib', $base . '/build-msvc/phpx.dll']
            : [
                $base . '/lib/libphpx.so',
                $base . '/lib/libphp.so',
                $base . '/lib64/libphpx.so',
            ];
        foreach ($candidates as $lib) {
            $kind = strpos($lib, 'phpx') !== false || strpos($lib, 'libphpx') !== false ? 'phpx' : 'php';
            typephp_add_runtime_lib($seen, $out, $lib, $kind, $currentVersion, $source, false);
        }
    }

    $ldPath = typephp_is_windows()
        ? (string)getenv('PATH')
        : (string)getenv('LD_LIBRARY_PATH');
    $pathSep = typephp_is_windows() ? ';' : ':';
    $pathLabel = typephp_is_windows() ? 'PATH' : 'LD_LIBRARY_PATH';
    if ($ldPath !== '') {
        foreach (explode($pathSep, $ldPath) as $dir) {
            $dir = rtrim(str_replace('\\', '/', $dir), '/');
            if ($dir === '') {
                continue;
            }
            $candidates = typephp_is_windows()
                ? [$dir . '/phpx.dll', $dir . '/php8embed.lib']
                : [$dir . '/libphpx.so', $dir . '/libphp.so'];
            foreach ($candidates as $lib) {
                $kind = strpos($lib, 'phpx') !== false || strpos($lib, 'libphpx') !== false ? 'phpx' : 'php';
                typephp_add_runtime_lib($seen, $out, $lib, $kind, $currentVersion, $pathLabel, false);
            }
        }
    }
}
