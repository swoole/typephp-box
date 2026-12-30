"""Exercise first-run migration in an isolated home using the compiled app."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile


def test(binary):
    with tempfile.TemporaryDirectory(prefix="box migration ") as tmp:
        root = Path(tmp) / '.typephp'
        root.mkdir()
        old = {
            'theme': 'light', 'lang': 'en', 'window': '{"width":900}', 'install': '/example',
            'settings.json': '{"tray_enabled":false}', 'projects.json': '[{"path":"/example"}]',
            'db-credentials.json': '{"mysql":{"password":"fixture only"}}',
        }
        for name, value in old.items():
            (root / ('flyenv-' + name)).write_text(value)
        (root / 'flyenv-cache').mkdir()
        (root / 'flyenv-unrelated').touch()
        data = root / 'box'
        env = {k: v for k, v in os.environ.items() if not k.startswith('TYPEPHP_')}
        env.update(HOME=tmp, USERPROFILE=tmp, TMPDIR=tmp, TEMP=tmp, TMP=tmp)

        def probe(flag, value):
            return subprocess.check_output([binary], cwd=tmp, timeout=12,
                                           env={**env, flag: value}, text=True).strip()

        assert json.loads(probe('TYPEPHP_RELEASE_INFO', '1'))['id'] == 'com.typephp.box'
        assert json.loads(probe('TYPEPHP_DESKTOP_SCHEMA', '1'))['windows'] == ['main']
        assert not data.exists()

        def settings():
            request = json.dumps({'id': 1, 'cmd': 'system_settings', 'payload': {}})
            result = probe('TYPEPHP_IPC_CMD', request)
            assert result.startswith('IPC_SINGLE='), result
            return json.loads(result.split('=', 1)[1])['result']['tray_enabled']

        assert settings() is False
        assert {p.name for p in data.iterdir()} == set(old)
        for name, value in old.items():
            assert (data / name).read_text() == value
            if os.name != 'nt':
                assert (data / name).stat().st_mode & 0o777 == 0o600
        (data / 'settings.json').write_text('{"tray_enabled":true}')
        (data / 'db-credentials.json').unlink()
        assert settings() is True
        assert not (data / 'db-credentials.json').exists()
        for name, value in old.items():
            assert (root / ('flyenv-' + name)).read_text() == value
        assert not list(root.glob('.box-*'))
        print('Box migration passed')


if __name__ == '__main__':
    test(Path(sys.argv[1]).resolve(strict=True))
