<?php

/** Persistent user settings stored next to window/theme/lang state. */
function typephp_settings_path(): string
{
    return typephp_home_dir() . '/.typephp/flyenv-settings.json';
}

function typephp_settings_load(): array
{
    $file = typephp_settings_path();
    if (!is_file($file)) {
        return ['tray_enabled' => true];
    }
    $data = json_decode((string)file_get_contents($file), true);
    if (!is_array($data)) {
        return ['tray_enabled' => true];
    }
    return [
        'tray_enabled' => !isset($data['tray_enabled']) || $data['tray_enabled'] !== false,
    ];
}

function typephp_settings_tray_enabled(): bool
{
    $settings = typephp_settings_load();
    return $settings['tray_enabled'];
}

function typephp_cmd_system_settings(): array
{
    return typephp_settings_load();
}

/** Update persisted settings and return the effective values. */
function typephp_cmd_settings_set(array $payload): array
{
    $settings = typephp_settings_load();
    if (isset($payload['tray_enabled'])) {
        $value = $payload['tray_enabled'];
        $settings['tray_enabled'] = $value === true || $value === 1 || $value === '1';
    }
    if (!typephp_write_json(typephp_settings_path(), $settings)) {
        return ['ok' => false, 'error' => 'cannot save settings'];
    }
    return $settings;
}
