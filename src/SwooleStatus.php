<?php

/** Swoole extension status of one PHP installation. */
#[Native]
final class SwooleStatus
{
    public string $install = '';
    public string $version = '';
    public string $phpBinary = '';
    public string $soPath = '';
    public bool $enabled = false;
    public string $swooleVersion = '';
    public bool $currentLoaded = false;
    public array $details = [];

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'install' => $this->install,
            'version' => $this->version,
            'php_binary' => $this->phpBinary,
            'so_path' => $this->soPath,
            'enabled' => $this->enabled,
            'swoole_version' => $this->swooleVersion,
            'current_loaded' => $this->currentLoaded,
            'details' => $this->details,
        ];
    }
}

function typephp_probe_swoole(PhpInstallation $install, bool $withDetails): SwooleStatus
{
    $status = new SwooleStatus();
    $status->install = $install->name;
    $status->version = $install->version;
    $status->phpBinary = $install->phpBinary;
    $status->currentLoaded = extension_loaded('swoole');

    $extensions = std::vector<PhpExtension>();
    typephp_scan_extensions($install, $extensions);
    foreach ($extensions as $ext) {
        if ($ext->name === 'swoole') {
            $status->soPath = $ext->file;
            $status->enabled = $ext->state === ExtensionState::Enabled;
            break;
        }
    }
    if ($status->soPath === '' && $install->extensionDir !== '') {
        $candidate = $install->extensionDir . (typephp_is_windows() ? '/php_swoole.dll' : '/swoole.so');
        if (is_file($candidate)) {
            $status->soPath = $candidate;
        }
    }

    if ($withDetails && $status->enabled && $install->phpBinary !== '') {
        $bin = escapeshellarg($install->phpBinary);
        $redir = typephp_is_windows() ? '2>NUL' : '2>/dev/null';
        $status->swooleVersion = trim((string)shell_exec(
            $bin . ' -r ' . escapeshellarg('echo swoole_version();') . ' ' . $redir
        ));
        $ri = (string)shell_exec($bin . ' --ri swoole ' . $redir);
        foreach (explode("\n", $ri) as $line) {
            $pos = strpos($line, '=>');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 2));
            if ($key !== '') {
                $status->details[$key] = $value;
            }
        }
    }
    return $status;
}
