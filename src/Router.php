<?php

/** JSON IPC entry called from cpp/webview_bridge.cc (WebKitGTK message handler). */
function typephp_dispatch(string $request_json): string
{
    $req = json_decode($request_json, true);
    $id = is_array($req) && isset($req['id']) ? $req['id'] : 0;
    $cmd = is_array($req) && isset($req['cmd']) ? (string)$req['cmd'] : '';
    $payload = is_array($req) && isset($req['payload']) && is_array($req['payload'])
        ? $req['payload'] : [];

    try {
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
        return (string)json_encode(['id' => $id, 'ok' => true, 'result' => $result]);
    } catch (Throwable $e) {
        return (string)json_encode(['id' => $id, 'ok' => false, 'error' => $e->getMessage()]);
    }
}
