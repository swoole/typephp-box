"""Exercise this checkout's trusted Linux artifacts without touching the system installation."""
import argparse
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'scripts'))
from install import Releases
from package import metadata
from release_common import ARCH, EXECUTABLE, SYSTEM, digest, require, smoke


def test(output, gui):
    require(SYSTEM == 'linux', 'Needs a Debian-based Linux host')
    info = metadata()
    label = f"{EXECUTABLE}-{info['version']}-linux-{ARCH}"
    portable = output / (label + '.zip')
    deb = output / (label + '.deb')
    sums = (output / (label + '.sha256')).read_text().splitlines()
    for path in (portable, deb):
        require(f'{digest(path)}  {path.name}' in sums, f'Checksum failure for {path}')
    with tempfile.TemporaryDirectory(prefix='box-install-') as tmp:
        root = Path(tmp)
        managed = root / 'portable installation'
        managed.mkdir()
        installer = Releases(managed)
        installer.install(portable, digest(portable))
        exe, _ = installer.checked(info['version'])
        for name in ('typephp-box', 'typephp-gui', 'jquery', 'php', 'swoole', 'phpx'):
            require((exe.parent / 'licenses' / (name + '.txt')).stat().st_size > 0, 'Missing notice ' + name)
        if gui:
            smoke(exe, info, gui=True)
        # A correctly transferred ZIP can still contain a stale binary.
        bad = root / 'stale.zip'
        major = int(info['version'].split('.')[0])
        with zipfile.ZipFile(portable) as src, zipfile.ZipFile(bad, 'w') as dst:
            for member in src.infolist():
                data = src.read(member)
                if member.filename == 'release.json':
                    manifest = json.loads(data)
                    manifest['app']['version'] = f'{major + 1}.0.0'
                    data = json.dumps(manifest).encode()
                member.compress_type = zipfile.ZIP_STORED
                dst.writestr(member, data)
        try:
            installer.install(bad, digest(bad))
        except ValueError as error:
            require('Binary metadata differs' in str(error), str(error))
        else:
            raise AssertionError('Accepted stale binary')
        require(Releases(managed).data['active'] == info['version'], 'Lost previous version')
        smoke(exe, info)
        # Use a private dpkg database, retaining the host's dependency versions.
        target = root / 'deb'
        db = target / 'var/lib/dpkg'
        (db / 'info').mkdir(parents=True)
        (db / 'updates').mkdir()
        deps = subprocess.check_output(['dpkg-deb', '-f', deb, 'Depends'], text=True)
        names = set(re.findall(r'(?:^|,\s*)([a-z0-9+.-]+)', deps))
        host = Path('/var/lib/dpkg')
        records = (host / 'status').read_text().split('\n\n')
        (db / 'status').write_text(''.join(record + '\n\n' for record in records
            if record.split('\n', 1)[0].removeprefix('Package: ') in names))
        for name in names:
            for path in (host / 'info').glob(name + '*.list'):
                if path.stem.split(':')[0] == name:
                    shutil.copyfile(path, db / 'info' / path.name)
        # The package only ships ordinary files. No maintainer scripts or triggers.
        control = root / 'control'
        subprocess.run(['dpkg-deb', '-e', deb, control], check=True)
        require({p.name for p in control.iterdir()} == {'control'}, 'Unexpected package hooks')
        dpkg = ['fakeroot', '--', 'dpkg', f'--root={target}', '--no-triggers']
        def apply(*args):
            result = subprocess.run([*dpkg, *args], capture_output=True, text=True)
            require(result.returncode == 0, result.stderr[-1800:])
            print(result.stdout.strip())

        apply('--install', deb)
        launcher = target / 'usr/bin' / EXECUTABLE
        require(launcher.resolve().is_relative_to(target), 'Launcher points outside installation')
        require(digest(launcher) == digest(exe), 'Binary differs between packages')
        for name in ('typephp-box', 'typephp-gui', 'jquery', 'php', 'swoole', 'phpx'):
            notice = Path('licenses') / (name + '.txt')
            require(digest(exe.parent / notice) == digest(launcher.resolve().parent / notice),
                    'License differs between packages')
        for root in (exe.parent, launcher.resolve().parent):
            require(not (root / 'lib').exists(), 'Unexpected bundled runtime')
            require(not (root / 'vendor').exists() and not (root / 'ui').exists(), 'Loose assets')
            require(not list(root.rglob('*.so*')), 'Shared library in package')
        smoke(launcher, info, gui=gui)
        apply('--purge', EXECUTABLE)
        require(not launcher.is_symlink() and not (target / 'usr/lib' / EXECUTABLE).exists(),
                'DEB purge left managed files')
        installer.uninstall()
        require(not list(managed.iterdir()), 'ZIP uninstall left managed files')
        print('Linux package tests passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--gui', action='store_true')
    parser.add_argument('--output', type=Path, default=ROOT / 'dist')
    args = parser.parse_args()
    test(args.output.resolve(), args.gui)
