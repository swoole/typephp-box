<?php

#[Native]
enum ExtensionState: string
{
    case Enabled = 'enabled';
    case Disabled = 'disabled';
}

#[Native]
final class PhpExtension
{
    public string $name = '';
    public string $file = '';
    public ExtensionState $state = ExtensionState::Disabled;
    public string $source = '';
    public bool $zend = false;
    public string $revision = '';
    public bool $writable = false;
    public bool $ambiguous = false;

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'name' => $this->name,
            'file' => $this->file,
            'state' => $this->state->value,
            'source' => $this->source,
            'zend' => $this->zend,
            'revision' => $this->revision,
            'writable' => $this->writable,
            'ambiguous' => $this->ambiguous,
        ];
    }
}

/** ini files that may declare extension= for one PHP installation. */
function typephp_scan_ini_files(PhpInstallation $install): std::vector<string>
{
    $files = std::vector<string>();
    if ($install->iniPath === '') {
        return $files;
    }
    $files[] = $install->iniPath;
    $scanDir = dirname($install->iniPath) . '/conf.d';
    $extra = glob($scanDir . '/*.ini');
    if (is_array($extra)) {
        foreach ($extra as $file) {
            if (is_file($file)) {
                $files[] = $file;
            }
        }
    }
    return $files;
}

/** Scan .so files in the active extension directory with ini enable state. */
#[Native]
function typephp_scan_extensions(PhpInstallation $install): std::vector<PhpExtension>
{
    $out = std::vector<PhpExtension>();
    if ($install->extensionDir === '') {
        return $out;
    }
    $declarations = [];
    $revisions = [];
    $permissions = [];
    foreach (typephp_scan_ini_files($install) as $iniFile) {
        typephp_job_checkpoint();
        $text = @file_get_contents($iniFile);
        if (!is_string($text)) continue;
        $revisions[$iniFile] = hash('sha256', $text);
        $permissions[$iniFile] = typephp_config_writable($iniFile);
        foreach (typephp_extension_declarations($text) as $row) {
            $id = $row['name'];
            if (isset($declarations[$id]) && $declarations[$id]['active']) {
                if ($row['active']) $declarations[$id]['ambiguous'] = true;
                continue;
            }
            $row['file'] = $iniFile;
            $declarations[$id] = $row;
        }
    }
    $pattern = typephp_is_windows()
        ? $install->extensionDir . '/*.dll'
        : $install->extensionDir . '/*.so';
    $files = glob($pattern);
    if (!is_array($files)) {
        return $out;
    }
    foreach ($files as $file) {
        $name = typephp_extension_id((string)$file);
        $ext = new PhpExtension();
        $ext->name = $name;
        $ext->file = $file;
        $row = $declarations[$name] ?? [];
        $ext->zend = (bool)($row['zend'] ?? in_array($name, ['opcache', 'xdebug'], true));
        $ext->ambiguous = (bool)($row['ambiguous'] ?? false);
        if ($row['active'] ?? false) $ext->state = ExtensionState::Enabled;
        $ext->source = (string)($row['file'] ?? $install->iniPath);
        $ext->revision = (string)($revisions[$ext->source] ?? '');
        $ext->writable = !$ext->ambiguous && (bool)($permissions[$ext->source] ?? false);
        $out[] = $ext;
    }
    return $out;
}

function typephp_extension_items(PhpInstallation $install): array
{
    $extensions = typephp_scan_extensions($install);
    $items = [];
    foreach ($extensions as $ext) {
        $items[] = $ext->toPayload();
    }
    return $items;
}
