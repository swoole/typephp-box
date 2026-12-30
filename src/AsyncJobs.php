<?php

function typephp_async_job_valid_id(string $id): bool
{
    return preg_match('/^[0-9]{10}_[a-f0-9]{13}$/D', $id) === 1;
}

/** Only the user's external editor or terminal outlives Box. */
function typephp_open_external_tool(string $script): void
{
    if (typephp_is_windows()) {
        $inner = (string)base64_encode(typephp_utf16le(
            '[Console]::OutputEncoding=[System.Text.Encoding]::UTF8;' . $script
        ));
        $launcher = 'Start-Process -FilePath "powershell" -ArgumentList '
            . '@("-NoProfile","-NonInteractive","-EncodedCommand",'
            . typephp_ps_quote($inner) . ') -WindowStyle Hidden';
        typephp_shell_exec('powershell -NoProfile -NonInteractive -EncodedCommand '
            . (string)base64_encode(typephp_utf16le($launcher)));
        return;
    }
    $guard = 'my $c=shift; my $pid=fork(); '
        . 'if(!$pid){setsid(); open STDIN,"</dev/null"; open STDOUT,">/dev/null"; open STDERR,">/dev/null"; '
        . 'exec "/bin/sh","-c",$c; exit 127;} exit 0;';
    typephp_shell_exec('/usr/bin/perl -MPOSIX=setsid -e ' . escapeshellarg($guard) . ' ' . escapeshellarg($script));
}

/** The only operations a worker may dispatch. UI and service mutations stay on
 *  the owning thread. Project registry operations share a serial lane. */
function typephp_job_commands(): array
{
    $commands = [
        'package_inventory' => 'apt', 'service_inventory' => 'systemd',
        'docker_inventory' => 'docker', 'warmup' => 'app_info',
    ];
    $reads = [
        'app_info', 'php_list', 'runtimes', 'php_detail', 'phpini_get', 'extension_list',
        'extension_detail', 'fpm_status', 'nginx_status', 'logs', 'databases',
        'docker_logs', 'apt_search', 'db_redis_info', 'db_redis_keys', 'db_redis_get',
        'db_sqlite_inspect', 'db_mysql_connect', 'db_mysql_tables', 'db_mysql_rows',
        'db_sql_tables', 'db_sql_query', 'db_sql_schema',
        'projects', 'project_add', 'project_remove', 'project_refresh', 'project_php',
    ];
    foreach ($reads as $read) {
        $commands[$read] = $read;
    }
    return $commands;
}

function typephp_job_command(string $kind): string
{
    $commands = typephp_job_commands();
    return (string)($commands[$kind] ?? '');
}

/** A function static belongs to the current TypePHP request. Only the two
 *  explicit atomic handles cross the thread boundary. */
function typephp_job_checkpoint(int $progress = 0, array $init = []): void
{
    static $context = [];
    if (count($init) > 0) {
        $context = $init;
    }
    if (!isset($context['cancel'])) {
        return;
    }
    if ($context['cancel']->get() !== 0) {
        throw new RuntimeException('job canceled');
    }
    if (microtime(true) >= $context['deadline']) {
        throw new RuntimeException('background job timed out');
    }
    if ($progress > 0) {
        $context['progress']->set($progress);
    }
}

function typephp_job_execute(string $kind, array $args): array
{
    if (typephp_is_selftest() && !in_array($kind, [
        'php_list', 'extension_list', 'phpini_get', 'fpm_status', 'projects', 'project_remove', 'warmup',
    ], true)) {
        return typephp_selftest_job($kind, $args);
    }
    $cmd = typephp_job_command($kind);
    if ($cmd === '') {
        throw new RuntimeException('unknown async job kind');
    }
    $request = ['id' => 1, 'cmd' => $cmd, 'payload' => $args, 'origin' => 'about:blank'];
    $response = json_decode(desktop_dispatch(typephp_registry(), 'worker', (string)json_encode($request)), true);
    if (!is_array($response) || ($response['ok'] ?? false) !== true || !is_array($response['result'] ?? null)) {
        throw new RuntimeException((string)($response['error'] ?? 'invalid worker response'));
    }
    $result = $response['result'];
    if (($result['error'] ?? '') !== '' && !isset($result['ok'])) {
        throw new RuntimeException((string)$result['error']);
    }
    return $kind === 'warmup' ? ['warmed' => true] : $result;
}

function typephp_async_job_start(array $payload): array
{
    $kind = (string)($payload['kind'] ?? '');
    if (typephp_job_command($kind) === '') {
        return ['state' => 'failed', 'error' => 'unknown async job kind'];
    }
    $args = is_array($payload['args'] ?? null) ? $payload['args'] : [];
    if (typephp_cache_force($payload)) {
        $args['refresh'] = true;
    }
    return typephp_thread_jobs('start', '', $kind, $args);
}

function typephp_async_job_status(array $payload, bool $cancel = false): array
{
    $id = (string)($payload['job_id'] ?? '');
    if (!typephp_async_job_valid_id($id)) {
        return ['state' => 'failed', 'error' => 'invalid job id'];
    }
    return typephp_thread_jobs($cancel ? 'cancel' : 'status', $id, '', []);
}

function typephp_async_cleanup_all(): void
{
    typephp_thread_jobs('shutdown', '', '', []);
}
