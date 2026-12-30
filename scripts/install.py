#!/usr/bin/env python3
"""Offline, unprivileged install/update of the portable FlyEnv ZIP."""
import argparse
import json
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import zipfile

from release_common import ARCH, SYSTEM, APP_ID, digest, entry, require, smoke, validate, version


def verify(package, sha256=None, public_key=None, signature=None):
    if public_key:
        require(signature and not sha256, 'Supply a detached signature and a trusted public key')
        subprocess.run(['openssl', 'dgst', '-sha256', '-verify', public_key,
                        '-signature', signature, package], check=True, capture_output=True)
    else:
        require(sha256 and not signature and digest(package) == sha256.lower(), 'SHA-256 mismatch')


def extract(package, target):
    with zipfile.ZipFile(package) as z:
        require(sum(f.file_size for f in z.infolist()) <= 1024**3, 'Archive too large')
        for member in z.infolist():
            name = member.filename
            parts = name.split('/')
            require(all(part not in ('', '.', '..') and not part.endswith((' ', '.'))
                        and not re.search(r'[:\\\x00-\x1f]', part) for part in parts), 'Invalid archive path')
            mode = member.external_attr >> 16
            require(not stat.S_ISLNK(mode), 'Unexpected symbolic link')
            path = target.joinpath(*parts)
            path.parent.mkdir(parents=True, exist_ok=True)
            with z.open(member) as src, path.open('xb') as dst:
                shutil.copyfileobj(src, dst)
            path.chmod(0o755 if mode & 0o111 else 0o644)


def metadata(directory):
    manifest = json.loads((directory / 'release.json').read_text(encoding='utf-8'))
    require(manifest['system'] == SYSTEM and manifest['arch'] == ARCH, 'Wrong OS or CPU architecture')
    info = validate(manifest['app'])
    require((directory / entry(info)).is_file(), 'Application executable missing')
    return info


def inventory(directory):
    require(directory.is_dir() and not directory.is_symlink(), 'Invalid managed directory')
    files = {}
    for file in directory.rglob('*'):
        require(not file.is_symlink(), 'Unexpected symbolic link')
        if file.is_file():
            files[file.relative_to(directory).as_posix()] = digest(file)
    return files


class Releases:
    """Only the state file determines what starts. Failed checks never change it."""

    def __init__(self, root):
        self.root = root
        self.state = root / 'installed.json'
        self.data = {'id': APP_ID, 'active': '', 'previous': '', 'files': {}}
        if self.state.is_file():
            self.data = json.loads(self.state.read_text(encoding='utf-8'))
            require(self.data['id'] == APP_ID, 'Different installation')
            for tag in self.data['files']:
                version(tag)

    def activate(self, tag, files):
        data = {'id': APP_ID, 'active': tag, 'previous': self.data['active'],
                'files': {**self.data['files'], tag: files}}
        with tempfile.TemporaryDirectory(dir=self.root) as tmp:
            path = Path(tmp) / 'installed.json'
            path.write_text(json.dumps(data, indent=2) + '\n', encoding='utf-8')
            path.replace(self.state)
        self.data = data
        print(f"Active {tag}, previous {data['previous'] or '-'}")

    def install(self, package, sha256=None, public_key=None, signature=None):
        with tempfile.TemporaryDirectory(dir=self.root) as tmp:
            local = Path(tmp) / 'bundle.zip'
            shutil.copyfile(package, local)
            verify(local, sha256, public_key, signature)
            stage = Path(tmp) / 'stage'
            extract(local, stage)
            info = metadata(stage)
            tag = info['version']
            active = self.data['active']
            require(not active or version(tag) > version(active), 'Expected a newer version')
            files = inventory(stage)
            target = self.root / tag
            exists = target.exists()
            if exists:
                require(self.data['files'].get(tag) == files == inventory(target), 'Version conflict')
            else:
                stage.rename(target)
            try:
                smoke(target / entry(info), info)
                require(inventory(target) == files, 'Files changed during self-test')
                self.activate(tag, files)
            except Exception:
                if not exists and self.data['active'] != tag:
                    target.rename(stage)
                raise

    def checked(self, tag):
        require(tag in self.data['files'], 'No such installed version')
        directory = self.root / tag
        require(inventory(directory) == self.data['files'][tag], f'Modified installation {tag}')
        info = metadata(directory)
        require(info['version'] == tag, 'Inconsistent installed version')
        return directory / entry(info), info

    def rollback(self):
        tag = self.data['previous']
        exe, info = self.checked(tag)
        smoke(exe, info)
        self.activate(tag, self.data['files'][tag])

    def uninstall(self):
        require(self.state.is_file(), 'Not installed')
        for tag in self.data['files']:
            self.checked(tag)
        for tag, files in self.data['files'].items():
            directory = self.root / tag
            for file in files:
                (directory / file).unlink()
            for folder in sorted(directory.rglob('*'), reverse=True):
                if folder.is_dir() and not any(folder.iterdir()):
                    folder.rmdir()
            if not any(directory.iterdir()):
                directory.rmdir()
        self.state.unlink()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root', required=True, type=Path, help='Dedicated installation directory')
    sub = parser.add_subparsers(dest='action', required=True)
    install = sub.add_parser('install')
    install.add_argument('package', type=Path)
    trust = install.add_mutually_exclusive_group(required=True)
    trust.add_argument('--public-key', type=Path)
    trust.add_argument('--sha256', help='Explicit trusted digest for a local build')
    for name in ('rollback', 'run', 'check', 'uninstall'):
        sub.add_parser(name)
    args = parser.parse_args()
    root = args.root.resolve()
    if args.action == 'install':
        root.mkdir(parents=True, exist_ok=True)
    lock = root / '.install-lock'
    lock.mkdir()
    try:
        releases = Releases(root)
        if args.action == 'install':
            sig = Path(str(args.package) + '.sig') if args.public_key else None
            releases.install(args.package, args.sha256, args.public_key, sig)
        elif args.action == 'rollback':
            releases.rollback()
        elif args.action == 'uninstall':
            releases.uninstall()
        else:
            exe, info = releases.checked(releases.data['active'])
            if args.action == 'check':
                smoke(exe, info)
            else:
                sys.exit(subprocess.call([exe]))
    finally:
        lock.rmdir()


if __name__ == '__main__':
    try:
        main()
    except (ValueError, KeyError, OSError, subprocess.SubprocessError, zipfile.BadZipFile) as error:
        sys.exit(str(error))
