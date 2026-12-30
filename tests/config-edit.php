<?php
// No installed PHP, extension, project or service is modified.
require __DIR__ . '/../src/ConfigEdit.php';
require __DIR__ . '/../src/Cache.php';
require __DIR__ . '/../src/Projects.php';

function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function typephp_is_windows(): bool { return PHP_OS_FAMILY === 'Windows'; }
function typephp_box_dir(): string { return $GLOBALS['root']; }
function typephp_known_php(string $path): bool { return in_array($path, ['/php/a', '/php/b'], true); }
function typephp_job_checkpoint(): void {}

$root = sys_get_temp_dir() . '/Box config ' . bin2hex(random_bytes(8));
check(mkdir($root, 0700), 'create directory');
try {
    $file = $root . '/pool.conf';
    $original = "[one]\r\npm.max_children = 2\r\n[two]\r\n  pm.max_children = 3 ; keep\r\n;pm.max_children = 7";
    file_put_contents($file, $original);
    chmod($file, 0640);
    $args = ['key' => 'pm.max_children', 'line' => 4, 'revision' => typephp_config_revision($file), 'value' => '6'];
    foreach ([['key' => 'other'], ['line' => 3], ['value' => "5\nother=2"], ['value' => "5\0"], ['value' => '"unclosed'], ['revision' => 'old']] as $bad) {
        check(!typephp_config_edit($file, $bad + $args, true)['ok'], 'accepted invalid edit');
    }
    check(file_get_contents($file) === $original, 'failed edits changed file');
    $edit = typephp_config_edit($file, $args, true);
    check($edit['ok'] && $edit['changed'], 'pool edit');
    $expected = str_replace('3 ; keep', '6 ; keep', $original);
    check(file_get_contents($file) === $expected, 'changed another pool or whitespace');
    if (!typephp_is_windows()) {
        check((fileperms($file) & 0777) === 0640, 'lost permissions');
        check((fileperms(typephp_config_backup_path($file, $edit['revision'])) & 0777) === 0600, 'backup permissions');
    }
    check(!typephp_config_edit($file, $args, true)['ok'], 'stale edit');
    $rejected = typephp_config_replace($file, 'outdated', 'different', true);
    check(!$rejected['ok'] && count(glob($root . '/backups/*')) === 1, 'failed write discarded undo');
    file_put_contents($file, 'external');
    check(!typephp_config_restore($file, $edit['revision'])['ok'], 'overwrote external edit');
    check(file_get_contents($file) === 'external', 'external update lost');
    file_put_contents($file, $expected);
    check(typephp_config_restore($file, $edit['revision'])['ok'], 'restore');
    check(file_get_contents($file) === $original, 'restore not byte exact');
    check(!typephp_config_restore($file, $edit['revision'])['ok'], 'restored twice');
    if (!typephp_is_windows()) {
        symlink($file, $root . '/alias');
        check(!typephp_config_edit($root . '/alias', $args, true)['ok'], 'replaced a symlink');
    }
    $text = ";extension=redis\r\nzend_extension = \"/path with spaces/xdebug.so\" ; note\r\nextension=php_curl.dll";
    file_put_contents($file, $text);
    $rows = typephp_extension_declarations($text);
    check(array_column($rows, 'name') === ['redis', 'xdebug', 'curl'], 'module names');
    check(!$rows[0]['active'] && $rows[1]['zend'], 'directive state');
    $off = typephp_extension_edit($file, 'xdebug', false, typephp_config_revision($file));
    check($off['ok'] && file_get_contents($file) === str_replace('zend_extension', ';zend_extension', $text), 'disable Zend');
    check(typephp_extension_edit($file, 'xdebug', true, $off['revision'])['ok'], 'enable Zend');
    check(file_get_contents($file) === $text, 'lost Zend path or comment');
    check(typephp_extension_edit($file, 'redis', true, typephp_config_revision($file))['ok'], 'enable module');
    check(file_get_contents($file) === substr($text, 1), 'created duplicate module');
    check(typephp_config_comment('"a;b"  ; keep') === '  ; keep', 'quoted semicolon');
    check(glob($root . '/.box-*') === [], 'temporary file leaked');

    check(typephp_projects_save([['path' => '/one'], ['path' => '/two']]), 'setup projects');
    foreach (['/one' => '/php/a', '/two' => '/php/b'] as $project => $php) {
        check(typephp_cmd_projects(['path' => $project, 'php_path' => $php], 'project_php')['ok'], 'bind');
    }
    check(!typephp_cmd_projects(['path' => '/one', 'php_path' => '/gone'], 'project_php')['ok'], 'invalid PHP');
    check(array_column(typephp_projects_load(), 'php_path') === ['/php/a', '/php/b'], 'independent bindings');
    check(typephp_cmd_projects(['path' => '/one', 'php_path' => ''], 'project_php')['ok'], 'unbind');
    check(array_column(typephp_projects_load(), 'php_path') === ['', '/php/b'], 'unbind touched second project');
    foreach (['{broken', '{}', '[null]'] as $bad) {
        file_put_contents(typephp_projects_path(), $bad);
        $failed = false;
        try { typephp_cmd_projects(['path' => '/one'], 'project_remove'); }
        catch (RuntimeException $e) { $failed = true; }
        check($failed && file_get_contents(typephp_projects_path()) === $bad, 'corrupt registry overwritten');
    }
    echo "Config edits, recovery and project binding passed\n";
} finally {
    foreach (glob($root . '/backups/*') as $path) unlink($path);
    if (is_dir($root . '/backups')) rmdir($root . '/backups');
    foreach (glob($root . '/*') as $path) unlink($path);
    rmdir($root);
}
