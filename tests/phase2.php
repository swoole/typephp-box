<?php
// Ordinary PHP checks for pieces that do not use TypePHP syntax. No command runs.
require __DIR__ . '/../src/AsyncJobs.php';
require __DIR__ . '/../src/Cache.php';
require __DIR__ . '/../src/BoxData.php';
require __DIR__ . '/../src/Databases.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/Projects.php';
require __DIR__ . '/../src/Languages.php';
require __DIR__ . '/../src/Systemd.php';

function check(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
}
function typephp_home_dir(): string { return $GLOBALS['root']; }
function typephp_is_windows(): bool { return $GLOBALS['windows']; }
function typephp_is_macos(): bool { return false; }
function typephp_is_selftest(): bool { return false; }
function typephp_has_sudo(): bool { return false; }
function typephp_split_fields(string $line): array { return explode(' ', $line); }
function typephp_fields_tail(array $items, int $index): string { return implode(' ', array_slice($items, $index)); }
function typephp_ps_quote(string $name): string { return "'$name'"; }
function typephp_ps_first_line(string $cmd): string
{
    check($cmd === "& 'mysql.exe' --version", 'wrong version command');
    return 'mysql 8.0';
}
function typephp_inventory_output(string $cmd): string
{
    if (str_contains($cmd, '--user')) throw new RuntimeException('user bus unavailable');
    return 'fixture.service loaded active running Example';
}
function typephp_timeout_cmd(string $duration, string $command): string { return $command; }
function typephp_shell_exec(string $command): string
{
    if (str_starts_with($command, 'command -v systemctl')) return '/fixture/systemctl';
    check(preg_match("/< '([^']+)'/", $command, $match) === 1, 'SQL path');
    $path = $match[1];
    check(file_get_contents($path) === 'SELECT 1', 'SQL payload');
    check(!in_array($path, $GLOBALS['paths'], true), 'SQL filename reused');
    $GLOBALS['paths'][] = $path;
    if ($GLOBALS['fail']) throw new RuntimeException('canceled');
    return $GLOBALS['rows'];
}

foreach (['async_job_start', 'service_stop', 'docker_prune_unused', 'window_close', 'db_redis_flush', 'fpm_stop'] as $cmd) {
    check(typephp_async_job_start(['kind' => $cmd])['state'] === 'failed', 'worker accepted ' . $cmd);
}
check(typephp_job_command('service_inventory') === 'systemd', 'inventory alias');
check(typephp_async_job_status(['job_id' => '../bad'])['state'] === 'failed', 'invalid job id');

$root = sys_get_temp_dir() . '/box-' . bin2hex(random_bytes(8));
check(mkdir($root, 0700), 'test directory');
$windows = true;
check(typephp_probe_version('mysql.exe', '%s --version') === 'mysql 8.0', 'version probe');
$windows = false;
$paths = [];
$fail = false;
try {
    $dir = $root . '/.typephp';
    $services = typephp_cmd_systemd(['refresh' => true]);
    check($services['counts']['running'] === 1 && $services['user_error'] === 'user bus unavailable',
        'optional user service failure erased system units');
    touch($dir);
    check(typephp_cmd_settings_set(['tray_enabled' => false])['ok'] === false, 'write failed silently');
    check(!typephp_projects_save([]), 'registry write failed silently');
    unlink($dir);
    $dir = typephp_box_dir();
    typephp_cmd_settings_set(['tray_enabled' => false]);
    check(!typephp_settings_tray_enabled(), 'settings round trip');
    check(typephp_projects_save([['path' => 'test']]), 'registry write');
    check(!typephp_projects_save([["path" => "\xff"]]), 'invalid JSON accepted');
    check(typephp_projects_load()[0]['path'] === 'test', 'failed write damaged previous data');
    check(glob($dir . '/*') === [typephp_projects_path(), typephp_settings_path()], 'leaked temporary file');

    $target = ['engine' => 'mysql', 'bin' => 'fake', 'host' => 'localhost', 'port' => 1234,
               'user' => '', 'database' => '', 'password' => ''];
    $rows = "a\tb\tc\r\n\t value \t\r\n";
    check(typephp_db_sql_rows($target, 'SELECT 1')['rows'] === [['', ' value ', '']], 'empty fields');
    $rows = "a\n\n";
    check(typephp_db_sql_rows($target, 'SELECT 1')['rows'] === [['']], 'empty row');
    $fail = true;
    try {
        typephp_db_sql_rows($target, 'SELECT 1');
        throw new RuntimeException('cancellation swallowed');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'canceled', 'wrong exception');
    }
    foreach ($paths as $file) check(!file_exists($file), 'leaked SQL file');
} finally {
    foreach ($paths as $file) if (is_file($file)) unlink($file);
    if (is_file($dir)) unlink($dir);
    if (is_dir($dir)) {
        foreach (glob($dir . '/*') as $file) unlink($file);
        rmdir($dir);
    }
    if (is_dir($root . '/.typephp')) rmdir($root . '/.typephp');
    rmdir($root);
}
echo "Phase 2 backend checks passed\n";
