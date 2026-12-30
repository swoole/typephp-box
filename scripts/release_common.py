"""Shared release checks. No build SDK or third-party Python packages required."""
import hashlib
import json
import os
from pathlib import Path
import platform
import re
import subprocess
import sys
import tempfile

APP_ID = 'com.typephp.box'
EXECUTABLE = 'typephp-box'
SYSTEM = {'darwin': 'macos', 'win32': 'windows'}.get(sys.platform, sys.platform)
ARCH = {'amd64': 'x86_64', 'aarch64': 'arm64'}.get(platform.machine().lower(), platform.machine().lower())


def require(ok, message):
    if not ok:
        raise ValueError(message)


def version(text):
    require(isinstance(text, str) and re.fullmatch(r'(?:0|[1-9]\d*)(?:\.(?:0|[1-9]\d*)){2}', text, re.ASCII),
            f'Expected major.minor.patch, got {text!r}')
    return tuple(map(int, text.split('.')))


def validate(info):
    require(isinstance(info, dict) and set(info) == {'id', 'name', 'executable', 'version'},
            'Invalid release metadata')
    require(info['id'] == APP_ID and info['executable'] == EXECUTABLE, 'Wrong application')
    require(isinstance(info['name'], str) and re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9 -]{0,62}', info['name']),
            'Invalid display name')
    version(info['version'])
    return info


def entry(info, system=SYSTEM):
    if system == 'macos':
        return Path(info['name'] + '.app', 'Contents', 'MacOS', EXECUTABLE)
    return Path(EXECUTABLE + ('.exe' if system == 'windows' else ''))


def digest(path):
    h = hashlib.sha256()
    with path.open('rb') as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b''):
            h.update(block)
    return h.hexdigest()


def clean_env():
    env = {k: v for k, v in os.environ.items() if not k.upper().startswith(
        ('TYPEPHP_', 'LD_', 'DYLD_', 'PHP_', 'PHPX_', 'PHPRC', 'WEBVIEW2_'))}
    if SYSTEM == 'windows':
        root = Path(env['SystemRoot'] if 'SystemRoot' in env else env['SYSTEMROOT'])
        env['PATH'] = os.pathsep.join((str(root / 'System32'), str(root)))
    else:
        env['PATH'] = '/usr/bin:/bin'
    return env


def smoke(binary, info, gui=False):
    """Check identity before invoking application tests. Never test a legacy binary."""
    binary = binary.resolve(strict=True)
    with tempfile.TemporaryDirectory(prefix='box-smoke-') as home:
        env = clean_env()
        env.update({key: home for key in ('HOME', 'USERPROFILE', 'TMPDIR', 'TEMP', 'TMP',
                                          'XDG_CONFIG_HOME', 'XDG_DATA_HOME', 'XDG_CACHE_HOME')})

        # A user may start Box in a project directory with custom PHP settings.
        if SYSTEM != 'windows':
            scan = Path(home) / 'conf.d'
            scan.mkdir()
            (Path(home) / 'php.ini').write_text('precision=14\n')
            (scan / '99-local.ini').write_text('precision=15\n')
            env.update(PHPRC=home, PHP_INI_SCAN_DIR=str(scan))

        def probe(flag):
            result = subprocess.run([binary], env={**env, flag: '1'}, cwd=home, timeout=45,
                                    capture_output=True, encoding='utf-8', errors='replace')
            require(result.returncode == 0, f'{flag} failed ({result.returncode})\n{result.stdout}\n{result.stderr}')
            return result.stdout.strip()

        require(json.loads(probe('TYPEPHP_RELEASE_INFO')) == info, 'Binary metadata differs from release')
        output = probe('TYPEPHP_WEBVIEW_SELFTEST' if gui else 'TYPEPHP_IPC_SELFTEST')
        required = ['EMBEDDED_SELFTEST=ok', 'REGISTRY_SELFTEST=ok', 'NAV_SELFTEST=ok', 'CONTAINER_SELFTEST=ok', 'THREAD_SELFTEST=ok']
        if gui:
            required.append('WEBVIEW_SELFTEST=ok')
        require(all(marker in output.splitlines() for marker in required)
                and re.search(r'^IPC_SELFTEST=ok=[1-9][0-9]* failed=0 asset=ok errors=$', output, re.M),
                f'Incomplete self-test\n{output}')
        print(output)
