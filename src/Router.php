<?php

/** Encode an IPC response with malformed UTF-8 neutralized. */
function typephp_ipc_json(array $data): string
{
    return (string)json_encode(typephp_json_clean($data));
}

/** JSON IPC entry called from cpp/flyenv_bridge.cc (WebView message handler). */
function typephp_dispatch(string $request_json): string
{
    $req = json_decode($request_json, true);
    $id = is_array($req) && isset($req['id']) ? $req['id'] : 0;
    $cmd = is_array($req) && isset($req['cmd']) ? (string)$req['cmd'] : '';
    $payload = is_array($req) && isset($req['payload']) && is_array($req['payload'])
        ? $req['payload'] : [];
    $origin = is_array($req) && isset($req['origin']) ? (string)$req['origin'] : '';

    try {
        if (!typephp_origin_allowed($origin) || !typephp_command_allowed($cmd)) {
            return typephp_ipc_json(['id' => $id, 'ok' => false,
                'error' => 'command not allowed']);
        }
        if ($cmd === 'dialog_open') {
            $title = isset($payload['title']) ? (string)$payload['title'] : 'Select file';
            $dir = isset($payload['default_dir']) ? (string)$payload['default_dir'] : '';
            $filters = isset($payload['filters']) && is_array($payload['filters'])
                ? (string)json_encode($payload['filters']) : '[]';
            $multiple = isset($payload['multiple']) && $payload['multiple'] === true ? 1 : 0;
            webview_dialog_open($title, $dir, $filters, $multiple);
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['opened' => true]]);
        }
        if ($cmd === 'dialog_select_dir') {
            $title = isset($payload['title']) ? (string)$payload['title'] : 'Select folder';
            $dir = isset($payload['default_dir']) ? (string)$payload['default_dir'] : '';
            webview_dialog_select_dir($title, $dir);
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['opened' => true]]);
        }
        if ($cmd === 'dialog_save') {
            $title = isset($payload['title']) ? (string)$payload['title'] : 'Save file';
            $path = isset($payload['default_path']) ? (string)$payload['default_path'] : '';
            $filters = isset($payload['filters']) && is_array($payload['filters'])
                ? (string)json_encode($payload['filters']) : '[]';
            webview_dialog_save($title, $path, $filters);
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['opened' => true]]);
        }
        if ($cmd === 'dialog_message') {
            $title = isset($payload['title']) ? (string)$payload['title'] : typephp_release_name();
            $message = isset($payload['message']) ? (string)$payload['message'] : '';
            $kind = isset($payload['kind']) ? (int)$payload['kind'] : 0;
            webview_dialog_message($title, $message, $kind);
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['shown' => true]]);
        }
        if ($cmd === 'dialog_confirm') {
            $title = isset($payload['title']) ? (string)$payload['title'] : typephp_release_name();
            $message = isset($payload['message']) ? (string)$payload['message'] : '';
            webview_dialog_confirm($title, $message);
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['opened' => true]]);
        }
        if ($cmd === 'window_close') {
            $force = isset($payload['force']) && $payload['force'] === true;
            /* force 用于托盘「退出」，直接退出主循环；否则走 close_requested 隐藏到托盘。 */
            if ($force) {
                webview_quit();
            } else {
                webview_close(0);
            }
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['ok' => true]]);
        }
        if ($cmd === 'window_navigate') {
            $url = isset($payload['url']) ? (string)$payload['url'] : '';
            if (strpos($url, 'typephp://') !== 0) {
                return typephp_ipc_json(['id' => $id, 'ok' => false,
                    'error' => 'only typephp:// navigation is allowed']);
            }
            webview_navigate($url);
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['ok' => true]]);
        }
        if ($cmd === 'window_focus') {
            webview_focus();
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['ok' => true]]);
        }
        if ($cmd === 'tray_set') {
            $menu = isset($payload['menu']) && is_array($payload['menu'])
                ? $payload['menu'] : [];
            if (count($menu) > 16) {
                $menu = array_slice($menu, 0, 16);
            }
            $icon = typephp_tray_icon_bytes();
            if ($icon !== '') {
                webview_tray_set_icon($icon);
            }
            $tooltip = isset($payload['tooltip']) ? (string)$payload['tooltip'] : typephp_release_name();
            webview_tray_set_tooltip($tooltip);
            webview_tray_set_menu((string)json_encode($menu, JSON_UNESCAPED_UNICODE));
            $show = (!isset($payload['show']) || $payload['show'] !== false)
                && typephp_settings_tray_enabled();
            if ($show) {
                webview_tray_show();
            }
            return typephp_ipc_json(['id' => $id, 'ok' => true,
                'result' => ['ok' => true, 'icon_bytes' => strlen($icon), 'menu' => count($menu)]]);
        }
        if ($cmd === 'tray_show') {
            webview_tray_show();
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['ok' => true]]);
        }
        if ($cmd === 'tray_hide') {
            webview_tray_hide();
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['ok' => true]]);
        }
        if ($cmd === 'clipboard_read') {
            return typephp_ipc_json(['id' => $id, 'ok' => true,
                'result' => ['text' => webview_clipboard_read()]]);
        }
        if ($cmd === 'clipboard_write') {
            $text = isset($payload['text']) ? (string)$payload['text'] : '';
            webview_clipboard_write($text);
            return typephp_ipc_json(['id' => $id, 'ok' => true,
                'result' => ['ok' => true, 'bytes' => strlen($text)]]);
        }
        if ($cmd === 'notify') {
            $title = isset($payload['title']) ? (string)$payload['title'] : typephp_release_name();
            $message = isset($payload['message']) ? (string)$payload['message'] : '';
            webview_notify($title, $message);
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['shown' => true]]);
        }
        if ($cmd === 'db_sql_tables' || $cmd === 'db_sql_schema' || $cmd === 'db_sql_query') {
            return typephp_ipc_json(['id' => $id, 'ok' => true,
                'result' => typephp_cmd_db_sql($payload, $cmd)]);
        }
        if ($cmd === 'window_state_save') {
            $x = isset($payload['x']) ? (int)$payload['x'] : -32000;
            $y = isset($payload['y']) ? (int)$payload['y'] : -32000;
            $w = isset($payload['width']) ? (int)$payload['width'] : 0;
            $h = isset($payload['height']) ? (int)$payload['height'] : 0;
            if ($w < 640 || $w > 3840 || $h < 400 || $h > 2160) {
                return typephp_ipc_json(['id' => $id, 'ok' => false,
                    'error' => 'invalid window size']);
            }
            if ($x !== -32000 && ($x < -4000 || $x > 8000)) {
                $x = -32000;
            }
            if ($y !== -32000 && ($y < -4000 || $y > 8000)) {
                $y = -32000;
            }
            $state = [
                'x' => $x,
                'y' => $y,
                'width' => $w,
                'height' => $h,
                'maximized' => isset($payload['maximized']) && $payload['maximized'] === true,
            ];
            $file = typephp_home_dir() . '/.typephp/flyenv-window';
            if (!typephp_write_json($file, $state)) {
                return typephp_ipc_json(['id' => $id, 'ok' => false, 'error' => 'cannot save window state']);
            }
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['saved' => true]]);
        }
        if ($cmd === 'theme_set') {
            $theme = isset($payload['theme']) && $payload['theme'] === 'light' ? 'light' : 'dark';
            $dir = typephp_home_dir() . '/.typephp';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $file = $dir . '/flyenv-theme';
            if (is_dir($dir)) {
                file_put_contents($file, $theme, LOCK_EX);
            }
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['theme' => $theme]]);
        }
        if ($cmd === 'lang_set') {
            $lang = isset($payload['lang']) && $payload['lang'] === 'en' ? 'en' : 'zh';
            $dir = typephp_home_dir() . '/.typephp';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $file = $dir . '/flyenv-lang';
            if (is_dir($dir)) {
                file_put_contents($file, $lang, LOCK_EX);
            }
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['lang' => $lang]]);
        }
        if ($cmd === 'warmup_start') {
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => typephp_warmup_start()]);
        }
        if ($cmd === 'selection_set') {
            $path = isset($payload['path']) ? (string)$payload['path'] : '';
            $ok = typephp_save_install_path($path);
            typephp_cache_clear_dynamic();
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => ['ok' => $ok, 'path' => $path]]);
        }
        if ($cmd === 'async_job_start') {
            $result = typephp_async_job_start($payload);
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => $result]);
        }
        if ($cmd === 'async_job_status' || $cmd === 'async_job_cancel') {
            $result = typephp_async_job_status($payload, $cmd === 'async_job_cancel');
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => $result]);
        }
        $systemAction = SystemActionId::tryFrom($cmd);
        if ($systemAction !== null) {
            $result = typephp_route_system_action($systemAction, $payload);
            return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => $result]);
        }
        $module = ModuleId::tryFrom($cmd);
        if ($module !== null) {
            // Native enum stays inside AOT code; only its value crosses the JSON boundary.
            $result = typephp_route($module, $payload);
        } else {
            $action = ActionId::tryFrom($cmd);
            $result = $action !== null
                ? typephp_route_action($action, $payload)
                : ['error' => 'unknown command: ' . $cmd];
        }
        return typephp_ipc_json(['id' => $id, 'ok' => true, 'result' => $result]);
    } catch (Throwable $e) {
        return typephp_ipc_json(['id' => $id, 'ok' => false, 'error' => $e->getMessage()]);
    }
}
