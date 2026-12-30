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

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'name' => $this->name,
            'file' => $this->file,
            'state' => $this->state->value,
            'source' => $this->source,
            'zend' => $this->zend,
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

/** Parse `extension=name` / `zend_extension=name` from ini lines. */
function typephp_ini_directive(string $line, string &$name): string
{
    $trimmed = trim($line);
    if ($trimmed === '' || $trimmed[0] === ';' || $trimmed[0] === '#') {
        return '';
    }
    $eq = strpos($trimmed, '=');
    if ($eq === false) {
        return '';
    }
    $key = trim(substr($trimmed, 0, $eq));
    if ($key !== 'extension' && $key !== 'zend_extension') {
        return '';
    }
    $name = trim(str_replace(['"', "'"], '', trim(substr($trimmed, $eq + 1))));
    return $key;
}

/** Scan .so files in the active extension directory with ini enable state. */
#[Native]
function typephp_scan_extensions(PhpInstallation $install): std::vector<PhpExtension>
{
    $out = std::vector<PhpExtension>();
    if ($install->extensionDir === '') {
        return $out;
    }
    $enabled = std::map<string, string>();
    $zend = std::map<string, bool>();
    foreach (typephp_scan_ini_files($install) as $iniFile) {
        typephp_job_checkpoint();
        $lines = explode("\n", (string)file_get_contents($iniFile));
        foreach ($lines as $line) {
            $name = '';
            $key = typephp_ini_directive((string)$line, $name);
            if ($key !== '' && $name !== '') {
                if (typephp_is_windows()) {
                    $name = (string)preg_replace('/\.dll$/i', '', $name);
                    $name = (string)preg_replace('/^php_/', '', $name);
                }
                $enabled[$name] = $iniFile;
                $zend[$name] = $key === 'zend_extension';
            }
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
        $base = basename($file);
        $name = typephp_is_windows()
            ? preg_replace('/^php_/', '', substr($base, 0, strlen($base) - 4))
            : substr($base, 0, strlen($base) - 3);
        $ext = new PhpExtension();
        $ext->name = $name;
        $ext->file = $file;
        if (isset($enabled[$name])) {
            $ext->zend = $zend[$name];
            $ext->state = ExtensionState::Enabled;
            $ext->source = $enabled[$name];
        }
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

/** Rewrite one ini file, enabling or disabling an extension directive. */
function typephp_toggle_ini_extension(string $iniFile, string $name, bool $enable): bool
{
    if ($iniFile === '' || !is_file($iniFile)) {
        return false;
    }
    $content = (string)file_get_contents($iniFile);
    $lines = preg_split('/\r?\n/', $content);
    if (!is_array($lines)) {
        return false;
    }
    $found = false;
    $out = [];
    foreach ($lines as $line) {
        $extName = '';
        $key = typephp_ini_directive((string)$line, $extName);
        if ($key !== '' && $extName === $name) {
            $found = true;
            if ($enable) {
                $out[] = ltrim((string)$line, " \t;");
            } else {
                $out[] = ';' . ltrim((string)$line, " \t;");
            }
        } else {
            $out[] = (string)$line;
        }
    }
    if (!$found && $enable) {
        if (count($out) > 0 && $out[count($out) - 1] !== '') {
            $out[] = '';
        }
        $out[] = 'extension=' . $name;
    }
    return file_put_contents($iniFile, implode("\n", $out) . "\n", LOCK_EX) !== false;
}

