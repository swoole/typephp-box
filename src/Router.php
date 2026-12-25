<?php

/** Encode an IPC response with malformed UTF-8 neutralized. */
function typephp_ipc_json(array $data): string
{
    return (string)json_encode(typephp_json_clean($data));
}

/** JSON IPC entry called from cpp/webview_bridge.cc (WebKitGTK message handler). */
function typephp_dispatch(string $request_json): string
{
    $req = json_decode($request_json, true);
    $id = is_array($req) && isset($req['id']) ? $req['id'] : 0;
    $cmd = is_array($req) && isset($req['cmd']) ? (string)$req['cmd'] : '';
    $payload = is_array($req) && isset($req['payload']) && is_array($req['payload'])
        ? $req['payload'] : [];

    try {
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
        if ($cmd === 'async_job_status') {
            $result = typephp_async_job_status($payload);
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
