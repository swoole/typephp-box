<?php
// Run with php -n tests/phase1.php. No installed PHP versions or daemons are used.
require __DIR__ . '/../src/FpmStatus.php';
require __DIR__ . '/../src/Selftest.php';
require __DIR__ . '/../src/AsyncJobs.php';
require __DIR__ . '/../src/Process.php';

final class PhpInstallation
{
    public string $name = 'php-8.4';
    public string $version = '8.4';
    public string $path = '';
}

function typephp_is_windows(): bool
{
    return $GLOBALS['windows'];
}

function check(bool $ok, string $case): void
{
    if (!$ok) {
        throw new RuntimeException($case);
    }
}

// Synthetic IPC replies test the polling decision without starting workers.
function typephp_dispatch(string $request): string
{
    $req = json_decode($request, true, 512, JSON_THROW_ON_ERROR);
    check($req['cmd'] === 'async_job_status', 'unexpected command');
    $reply = $GLOBALS['reply'];
    return json_encode(['id' => $req['id'], 'ok' => true, 'result' => $reply], JSON_THROW_ON_ERROR);
}

foreach (['TYPEPHP_IPC_SELFTEST', 'TYPEPHP_WEBVIEW_SELFTEST'] as $mode) {
    putenv($mode . '=1');
    $blocked = false;
    try {
        typephp_shell_exec('echo fixture');
    } catch (RuntimeException $e) {
        $blocked = $e->getMessage() === 'unexpected process launch during selftest';
    }
    check($blocked, 'external process allowed in ' . $mode);
    putenv($mode);
}

$root = sys_get_temp_dir() . '/flyenv phase1-' . bin2hex(random_bytes(8));
check(mkdir($root, 0700), 'create fixture root');
try {
    $install = new PhpInstallation();
    $install->path = $root . '/php-8.4';
    $other = $root . '/php-8.4.1';
    foreach ([$install->path, $other] as $dir) {
        mkdir($dir . '/etc', 0700, true);
        mkdir($dir . '/bin', 0700);
        touch($dir . '/etc/php-fpm.conf');
        touch($dir . '/bin/php-fpm');
        touch($dir . '/bin/php-fpm.exe');
    }
    foreach ([false, true] as $windows) {
        $cmd = static fn(string $path): string => $windows
            ? '"' . $path . '/bin/php-fpm.exe" -y "' . $path . '/etc/php-fpm.conf" -D'
            : 'php-fpm: master process (' . $path . '/etc/php-fpm.conf)';
        $own = $cmd($install->path);
        $foreign = $cmd($other);
        check(!typephp_probe_fpm($install, [12 => $foreign], false)->running, 'shared path prefix');
        check(!typephp_probe_fpm($install, [12 => 'echo ' . $own], false)->running, 'embedded command');
        check(!typephp_probe_fpm($install, [1 => $own], false)->running, 'invalid PID');
        $a = typephp_probe_fpm($install, [12 => $foreign, 34 => $own], false);
        $b = typephp_probe_fpm($install, [34 => $own, 12 => $foreign], false);
        check($a->masterPid === 34 && typephp_fpm_same_master($a, $b), 'order-independent exact match');
        $two = typephp_probe_fpm($install, [34 => $own, 56 => $own], false);
        check($two->ambiguous && $two->masterPid === 0 && !typephp_fpm_same_master($a, $two), 'ambiguous reload');
        $replacement = typephp_probe_fpm($install, [56 => $own], false);
        check(!typephp_fpm_same_master($a, $replacement), 'replacement PID');
        if (PHP_OS_FAMILY !== 'Windows') {
            $alias = $root . '/alias';
            symlink($install->path, $alias);
            check(typephp_probe_fpm($install, [34 => $cmd($alias)], false)->masterPid === 34, 'symlink');
            unlink($alias);
        }
    }
} finally {
    foreach ([$install->path, $other] as $dir) {
        unlink($dir . '/etc/php-fpm.conf');
        unlink($dir . '/bin/php-fpm');
        unlink($dir . '/bin/php-fpm.exe');
        rmdir($dir . '/etc');
        rmdir($dir . '/bin');
        rmdir($dir);
    }
    if (is_link($root . '/alias')) {
        unlink($root . '/alias');
    }
    rmdir($root);
}

$ok = ['id' => 52, 'ok' => true, 'result' => ['ok' => true]];
$error = ['id' => 52, 'ok' => true, 'result' => ['ok' => false, 'error' => 'project not registered']];
$reject = ['id' => 52, 'ok' => false, 'error' => 'command not allowed'];
check(typephp_selftest_matches($error, 52, '', 'project not registered', ''), 'expected business failure');
check(!typephp_selftest_matches($ok, 52, '', 'project not registered', ''), 'unexpected business success');
check(!typephp_selftest_matches($error, 52, '', 'invalid project directory', ''), 'wrong reason');
check(!typephp_selftest_matches($error, 52, '', '', ''), 'unexpected business failure');
check(typephp_selftest_matches($reject, 52, 'command not allowed', '', ''), 'expected IPC rejection');
check(!typephp_selftest_matches($ok, 52, 'command not allowed', '', ''), 'unexpected IPC success');
check(!typephp_selftest_matches($ok, 53, '', '', ''), 'wrong id');

$job = ['job_id' => '1700000000_123456789abcd', 'kind' => 'docker_inventory', 'state' => 'running'];
$reply = $job;
$detail = '';
$reply['state'] = 'failed';
check(!typephp_selftest_wait($job, 'docker_inventory', $detail), 'failed job');
$reply['state'] = 'done';
$reply['result'] = ['containers' => [], 'error' => 'failed'];
check(!typephp_selftest_wait($job, 'docker_inventory', $detail), 'failed inventory');
$reply['result']['error'] = '';
check(!typephp_selftest_wait($job, 'package_inventory', $detail), 'unexpected kind');
check(typephp_selftest_wait($job, 'docker_inventory', $detail), 'completed inventory');
$reply['result']['ok'] = false;
check(!typephp_selftest_wait($job, 'docker_inventory', $detail), 'unsuccessful inventory');
$reply['state'] = 'running';
check(!typephp_selftest_wait($job, 'docker_inventory', $detail), 'timed out job');
check(str_contains($detail, 'async job timeout'), 'timeout diagnostic');
echo "Phase 1 regression checks passed\n";
