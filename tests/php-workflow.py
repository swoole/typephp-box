"""Exercise compiled Box in a temporary HOME. Only fixture files may be edited."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile


def test(binary, home):
    env = {k: v for k, v in os.environ.items() if not k.startswith('TYPEPHP_')}
    env.update(HOME=str(home), USERPROFILE=str(home), TMPDIR=str(home))

    def ipc(cmd, fail=False, **payload):
        data = json.dumps({'id': 1, 'cmd': cmd, 'payload': payload})
        out = subprocess.check_output([binary], cwd=home, timeout=30, text=True,
                                      env={**env, 'TYPEPHP_IPC_CMD': data})
        marker = 'IPC_SINGLE='
        assert marker in out, cmd
        reply = json.loads(out.split(marker, 1)[1])
        assert reply['ok'], (cmd, reply.get('error'))
        result = reply['result']
        assert bool(result.get('error')) == fail, (cmd, result.get('error'))
        return result

    prefix = home / '.phpbrew/php/php-8.5-test'
    for folder in ('bin', 'etc/conf.d', 'etc/php-fpm.d', 'lib/php/extensions/fixture', 'include/php/main'):
        (prefix / folder).mkdir(parents=True)
    (prefix / 'include/php/main/php_version.h').write_text('#define PHP_VERSION "8.5.0"\n#define PHP_VERSION_ID 80500\n')
    (prefix / 'bin/php').touch()
    ini = prefix / 'etc/php.ini'
    ini.write_text('memory_limit = 64M\n;memory_limit = 32M\n')
    extra = prefix / 'etc/conf.d/90-test.ini'
    extra.write_text(';memory_limit = 128M\nzend_extension = "xdebug.so" ; keep\n')
    (prefix / 'lib/php/extensions/fixture/xdebug.so').touch()
    conf = prefix / 'etc/php-fpm.d/example.conf'
    original = b'[one]\r\npm.max_children = 3\r\n[two]\r\npm.max_children = 4 ; note\r\n'
    conf.write_bytes(original)
    path = str(prefix)
    installs = ipc('php_list', refresh=True)['items']
    assert any(item['path'] == path and item['version'] == '8.5.0' for item in installs)
    for item in installs:
        if item['source'] == 'system':
            assert not item['managed']
            assert ipc('phpini_set', True, path=item['path'])['error'] == 'config.readonly'
    assert ipc('selection_set', path=path)['ok']
    assert ipc('php_detail')['path'] == path
    row = next(x for x in ipc('phpini_get', path=path)['items'] if x['key'] == 'memory_limit')
    assert row['active'] and row['value'] == '64M' and row['source'] == str(ini)
    args = dict(file=str(ini), key=row['key'], line=row['line'], revision=row['revision'], value='256M')
    ipc('phpini_set', True, **args)
    saved = ipc('phpini_set', path=path, **args)
    assert ini.read_text() == 'memory_limit = 256M\n;memory_limit = 32M\n'
    ipc('phpini_set', True, path=path, **args)
    assert ipc('config_restore', path=path, file=str(ini), revision=saved['revision'])['ok']
    assert ini.read_text().startswith('memory_limit = 64M')
    ext = ipc('extension_list', path=path)['items'][0]
    assert ext['name'] == 'xdebug' and ext['zend'] and ext['state'] == 'enabled'
    saved = ipc('extension_toggle', path=path, name='xdebug', enable=False, file=ext['source'], revision=ext['revision'])
    assert ';zend_extension' in extra.read_text()
    ipc('config_restore', path=path, file=str(extra), revision=saved['revision'])
    assert '\nzend_extension' in extra.read_text()
    pools = ipc('fpm_status', path=path, refresh=True)['config_items']
    assert [item['section'] for item in pools] == ['one', 'two']
    saved = ipc('fpm_config_set', path=path, file=str(conf), key=pools[1]['key'], value='9',
                line=pools[1]['line'], revision=pools[1]['revision'])
    assert conf.read_bytes() == original.replace(b'4 ;', b'9 ;')
    ipc('config_restore', path=path, scope='fpm', file=str(conf), revision=saved['revision'])
    assert conf.read_bytes() == original
    project = home / 'Sample Project'
    project.mkdir()
    manifest = project / 'composer.json'
    source = '{"require":{"php":"^8.5","ext-json":"*"}}'
    manifest.write_text(source)
    ipc('project_add', path=str(project))
    ipc('project_php', path=str(project), php_path=path)
    for action in ['project_refresh', 'project_add', 'project_list']:
        rows = ipc(action, path=str(project), refresh=True)['projects']
        assert rows[0]['php_path'] == path
    ipc('project_remove', path=str(project))
    assert manifest.read_text() == source
    print('PHP selection, configuration, extensions, FPM pools and project binding passed')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='Box workflow ') as tmp:
        test(Path(sys.argv[1]).resolve(strict=True), Path(tmp))
