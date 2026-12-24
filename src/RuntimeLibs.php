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
        $candidates = [$install->path . '/lib/libphp.so', $install->path . '/lib/libphp.dylib'];
        foreach ($candidates as $lib) {
            typephp_add_runtime_lib(
                $seen, $out, $lib, 'php', $install->version,
                'PHP install: ' . $install->name, $install->version === $currentVersion
            );
        }
    }

    $phpxHome = (string)getenv('PHPX_HOME');
    $home = (string)getenv('HOME');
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
        $candidates = [
            $base . '/lib/libphpx.so',
            $base . '/lib/libphp.so',
            $base . '/lib64/libphpx.so',
        ];
        foreach ($candidates as $lib) {
            $kind = strpos($lib, 'libphpx') !== false ? 'phpx' : 'php';
            typephp_add_runtime_lib($seen, $out, $lib, $kind, $currentVersion, $source, false);
        }
    }

    $ldPath = (string)getenv('LD_LIBRARY_PATH');
    if ($ldPath !== '') {
        foreach (explode(':', $ldPath) as $dir) {
            if ($dir === '') {
                continue;
            }
            $candidates = [rtrim($dir, '/') . '/libphpx.so', rtrim($dir, '/') . '/libphp.so'];
            foreach ($candidates as $lib) {
                $kind = strpos($lib, 'libphpx') !== false ? 'phpx' : 'php';
                typephp_add_runtime_lib($seen, $out, $lib, $kind, $currentVersion, 'LD_LIBRARY_PATH', false);
            }
        }
    }
}
