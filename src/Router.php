<?php

/** FlyEnv owns its business commands. SDK plugins are explicitly selected per build. */
function typephp_registry(): array
{
    static $routes = [];
    if (count($routes) > 0) {
        return $routes;
    }
    $commands = [
        'theme_set', 'lang_set', 'warmup_start', 'selection_set',
        'async_job_start', 'async_job_status', 'async_job_cancel',
        'window_close', 'window_navigate', 'window_focus', 'window_state_save',
        'tray_set', 'tray_show', 'tray_hide', 'db_sql_tables', 'db_sql_schema', 'db_sql_query',
    ];
    foreach (ModuleId::cases() as $module) {
        $commands[] = $module->value;
    }
    foreach (ActionId::cases() as $action) {
        $commands[] = $action->value;
    }
    foreach (SystemActionId::cases() as $systemAction) {
        $commands[] = $systemAction->value;
    }
    $title = typephp_release_name();
    $plugins = [
        desktop_plugin('flyenv', 'typephp_app_command', $commands, [], [
            'theme_set' => ['payload' => '{ theme: "light" | "dark" }', 'result' => '{ theme: "light" | "dark" }'],
            'lang_set' => ['payload' => '{ lang: "zh" | "en" }', 'result' => '{ lang: "zh" | "en" }'],
            'window_focus' => ['payload' => 'void', 'result' => '{ ok: boolean }'],
            'window_close' => ['payload' => '{ force?: boolean }', 'result' => '{ ok: boolean }'],
            'async_job_start' => ['payload' => '{ kind: string; args?: Record<string, unknown>; refresh?: boolean }'],
            'async_job_status' => ['payload' => '{ job_id: string }'],
            'async_job_cancel' => ['payload' => '{ job_id: string }'],
        ]),
        desktop_interaction_plugin([
            'zh' => ['title' => 'FlyEnv', 'items' => [
                'projects' => '项目管理', 'logs' => '日志', 'display' => '移到下一显示器并居中', 'quit' => '退出',
            ]],
            'en' => ['title' => 'FlyEnv', 'items' => [
                'projects' => 'Projects', 'logs' => 'Logs', 'display' => 'Center on next display', 'quit' => 'Quit',
            ]],
        ]),
        desktop_clipboard_plugin(),
        desktop_notification_plugin($title),
        desktop_dialog_plugin($title),
    ];
    $routes = desktop_registry($plugins, [
        'main' => array_merge($commands, [
            'menu_set', 'monitors', 'monitor_center',
            'clipboard_read', 'clipboard_write', 'notify', 'dialog_open', 'dialog_select_dir',
            'dialog_save', 'dialog_message', 'dialog_confirm',
        ]),
        'worker' => array_values(typephp_job_commands()),
    ]);
    return $routes;
}

/** FlyEnv has one native window. A worker enters through a separate trusted call. */
function typephp_dispatch(string $request_json): string
{
    return desktop_dispatch(typephp_registry(), 'main', $request_json);
}

function typephp_app_command(string $window, string $cmd, array $payload, array $options): array
{
    if ($cmd === 'window_close') {
        $force = isset($payload['force']) && $payload['force'] === true;
        /* force 用于托盘「退出」，直接退出主循环；否则走 close_requested 隐藏到托盘。 */
        if ($force) {
            webview_quit();
        } else {
            webview_close(0);
        }
        return ['ok' => true];
    }
    if ($cmd === 'window_navigate') {
        $url = isset($payload['url']) ? (string)$payload['url'] : '';
        if (strpos($url, 'typephp://') !== 0) {
            throw new RuntimeException('only typephp:// navigation is allowed');
        }
        webview_navigate($url);
        return ['ok' => true];
    }
    if ($cmd === 'window_focus') {
        webview_focus();
        return ['ok' => true];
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
        return ['ok' => true, 'icon_bytes' => strlen($icon), 'menu' => count($menu)];
    }
    if ($cmd === 'tray_show') {
        webview_tray_show();
        return ['ok' => true];
    }
    if ($cmd === 'tray_hide') {
        webview_tray_hide();
        return ['ok' => true];
    }
    if ($cmd === 'db_sql_tables' || $cmd === 'db_sql_schema' || $cmd === 'db_sql_query') {
        return typephp_cmd_db_sql($payload, $cmd);
    }
    if ($cmd === 'window_state_save') {
        $x = isset($payload['x']) ? (int)$payload['x'] : -32000;
        $y = isset($payload['y']) ? (int)$payload['y'] : -32000;
        $w = isset($payload['width']) ? (int)$payload['width'] : 0;
        $h = isset($payload['height']) ? (int)$payload['height'] : 0;
        if ($w < 640 || $w > 3840 || $h < 400 || $h > 2160) {
            throw new RuntimeException('invalid window size');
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
            throw new RuntimeException('cannot save window state');
        }
        return ['saved' => true];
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
        return ['theme' => $theme];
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
        return ['lang' => $lang];
    }
    if ($cmd === 'warmup_start') {
        return typephp_warmup_start();
    }
    if ($cmd === 'selection_set') {
        $path = isset($payload['path']) ? (string)$payload['path'] : '';
        $ok = typephp_save_install_path($path);
        typephp_cache_clear_dynamic();
        return ['ok' => $ok, 'path' => $path];
    }
    if ($cmd === 'async_job_start') {
        $result = typephp_async_job_start($payload);
        return $result;
    }
    if ($cmd === 'async_job_status' || $cmd === 'async_job_cancel') {
        $result = typephp_async_job_status($payload, $cmd === 'async_job_cancel');
        return $result;
    }
    $systemAction = SystemActionId::tryFrom($cmd);
    if ($systemAction !== null) {
        $result = typephp_route_system_action($systemAction, $payload);
        return $result;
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
    return $result;
}
