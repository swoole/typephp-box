"""Exercise a single disposable Linux FPM pool. Requires an unprivileged test account."""
import json
import os
from pathlib import Path
import signal
import subprocess
import sys
import tempfile
import time


def test(box, fpm, home):
    prefix = home / '.phpbrew/php/php-8.5-test'
    for folder in ('bin', 'sbin', 'etc', 'include/php/main'):
        (prefix / folder).mkdir(parents=True)
    (prefix / 'include/php/main/php_version.h').write_text('#define PHP_VERSION "8.5.0"\n#define PHP_VERSION_ID 80500\n')
    (prefix / 'bin/php').touch()
    (prefix / 'sbin/php-fpm').symlink_to(fpm)
    config = prefix / 'etc/php-fpm.conf'
    pidfile = home / 'master.pid'
    sock = home / 'pool.sock'
    env = {k: v for k, v in os.environ.items() if not k.startswith('TYPEPHP_')}
    env.update(HOME=str(home), TMPDIR=str(home), PHP_INI_SCAN_DIR='', PHPRC='/dev/null')

    def ipc(cmd, **kwargs):
        data = dict(id=1, cmd=cmd, payload=dict(path=str(prefix), refresh=True, **kwargs))
        out = subprocess.check_output([box], env={**env, 'TYPEPHP_IPC_CMD': json.dumps(data)},
                                      timeout=20, cwd=home, text=True)
        reply = json.loads(out.split('IPC_SINGLE=', 1)[1])
        assert reply['ok'], reply
        return reply['result']

    def own_master(pid):
        if pid <= 1:
            return False
        proc = Path('/proc') / str(pid)
        expected = f'php-fpm: master process ({config})'.encode()
        try:
            return (proc / 'exe').resolve(strict=True) == fpm and (proc / 'cmdline').read_bytes().rstrip(b'\0 ') == expected
        except FileNotFoundError:
            return False

    try:
        config.write_text('[global]\ninvalid_setting = yes\n')
        invalid = ipc('fpm_start')
        assert 'configuration check failed' in invalid.get('error', '') and not pidfile.exists(), invalid
        config.write_text(f"""[global]
pid = {pidfile}
error_log = {home}/fpm.log
[fixture]
listen = {sock}
pm = static
pm.max_children = 1
""")
        started = ipc('fpm_start')
        assert started.get('ok'), started
        pid = int(pidfile.read_text())
        assert own_master(pid) and sock.is_socket()
        status = ipc('fpm_status')
        assert status['running'] and not status['ambiguous'] and status['master_pid'] == pid
        assert not ipc('fpm_start')['ok']
        assert not ipc('fpm_stop', master_pid=pid + 1)['ok'] and own_master(pid)
        stopped = ipc('fpm_stop', master_pid=pid)
        assert stopped.get('ok'), stopped
        assert not ipc('fpm_status')['running'] and not own_master(pid)
        print('Isolated FPM validation, start, PID guard and stop passed')
    finally:
        if pidfile.exists():
            pid = int(pidfile.read_text())
            if own_master(pid):
                os.kill(pid, signal.SIGTERM)
                for _ in range(40):
                    if not own_master(pid):
                        break
                    time.sleep(.05)
                assert not own_master(pid), 'Temporary pool did not exit'


if __name__ == '__main__':
    if not sys.platform.startswith('linux') or os.geteuid() == 0:
        raise SystemExit('Run as an unprivileged Linux user')
    with tempfile.TemporaryDirectory(prefix='box-fpm-', dir='/tmp') as tmp:
        test(Path(sys.argv[1]).resolve(strict=True), Path(sys.argv[2]).resolve(strict=True), Path(tmp))
