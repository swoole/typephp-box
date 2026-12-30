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

/** Only the native host supplies the window label. */
function typephp_box_dispatch(string $source, string $request): string
{
    return desktop_dispatch(typephp_registry(), $source, $request);
}

function typephp_box_run(string $title, string $html, bool $selftest): int
{
    $release = typephp_release_info();
    desktop_configure('typephp_asset_read', 'typephp_async_cleanup_all', 1, $selftest ? 1 : 0);
    webview_on_event('typephp_webview_on_event');
    webview_set_csp(typephp_default_csp());
    return desktop_run((string)$release['id'], $title, $html, 'typephp_box_dispatch');
}
