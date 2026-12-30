<?php

/** Content-Security-Policy applied to the embedded UI document. */
function typephp_default_csp(): string
{
    return "default-src 'self' typephp: data: blob:; "
        . "script-src 'self' 'unsafe-inline' typephp: data:; "
        . "style-src 'self' 'unsafe-inline' typephp: data:; "
        . "img-src 'self' typephp: data: blob:; "
        . "font-src 'self' typephp: data:; "
        . "connect-src 'none'; object-src 'none'; base-uri 'none';";
}

/** Read an embedded UI asset for the typephp://asset/ custom protocol. */
function typephp_asset_read(string $path): string
{
    if ($path === '' || $path[0] === '/' || strpos($path, '..') !== false
        || strpos($path, '\\') !== false || strpos($path, ':') !== false) {
        return '';
    }
    if (strpos($path, 'ui/') !== 0) {
        return '';
    }
    $file = __DIR__ . '/../' . $path;
    if (!is_file($file)) {
        return '';
    }
    return (string)file_get_contents($file);
}

/** Embedded tray icon bytes (ICO on Windows, PNG on Linux/macOS). */
function typephp_tray_icon_bytes(): string
{
    $asset = typephp_is_windows() ? 'ui/assets/tray.ico' : 'ui/assets/logo.png';
    return typephp_asset_read($asset);
}

/** Window event callback registered via webview_on_event(). */
function typephp_webview_on_event(string $event_json): int
{
    $event = json_decode($event_json, true);
    $type = is_array($event) && isset($event['type']) ? (string)$event['type'] : '';
    webview_emit('window_event', $event_json);
    if ($type === 'close_requested') {
        /* 托盘启用时关闭窗口只隐藏到托盘；禁用托盘时允许真正退出，
           避免窗口消失后没有托盘入口可以恢复。 */
        if (typephp_settings_tray_enabled()) {
            webview_hide();
            return 0;
        }
        return 1;
    }
    return 1;
}

/** Only inline/about/typephp origins may invoke backend commands. */
function typephp_origin_allowed(string $origin): bool
{
    if ($origin === '' || $origin === 'about:blank') {
        return true;
    }
    return strpos($origin, 'typephp://') === 0;
}

/** Framework-level allowlist; enum cases and explicit commands only. */
function typephp_command_allowed(string $cmd): bool
{
    if ($cmd === 'theme_set' || $cmd === 'lang_set' || $cmd === 'warmup_start'
        || $cmd === 'selection_set' || $cmd === 'async_job_start' || $cmd === 'async_job_status' || $cmd === 'async_job_cancel'
        || $cmd === 'dialog_open' || $cmd === 'dialog_select_dir'
        || $cmd === 'dialog_save' || $cmd === 'dialog_message'
        || $cmd === 'dialog_confirm' || $cmd === 'window_close' || $cmd === 'window_navigate'
        || $cmd === 'window_focus' || $cmd === 'tray_set' || $cmd === 'tray_show'
        || $cmd === 'tray_hide' || $cmd === 'clipboard_read' || $cmd === 'clipboard_write'
        || $cmd === 'notify' || $cmd === 'db_sql_tables' || $cmd === 'db_sql_schema'
        || $cmd === 'db_sql_query' || $cmd === 'window_state_save') {
        return true;
    }
    if (SystemActionId::tryFrom($cmd) !== null) {
        return true;
    }
    if (ModuleId::tryFrom($cmd) !== null) {
        return true;
    }
    return ActionId::tryFrom($cmd) !== null;
}
