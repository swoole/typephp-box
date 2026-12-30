#!/usr/bin/env python3
"""Stage a native Box build, test the relocated runtime, then publish locally."""
import argparse
import json
import os
from pathlib import Path
import plistlib
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile

from gui_sdk import gui_sdk
from release_common import ARCH, SYSTEM, EXECUTABLE, clean_env, digest, entry, require, smoke, validate

ROOT = Path(__file__).resolve().parents[1]


def metadata(root=ROOT, sync=False):
    info = validate(json.loads((root / 'ui/release.json').read_text(encoding='utf-8')))
    for platform in ('linux', 'macos', 'windows'):
        project = root / f'project.{platform}.yml'
        source = project.read_text(encoding='utf-8')
        updated = source
        for key, value in [('name', info['executable']), ('version', info['version'])]:
            updated, count = re.subn(rf'^{key}:.*$', f'{key}: {value}', updated, flags=re.M)
            require(count == 1, f'Invalid {key} in {project}')
        if source != updated:
            require(sync, f'Stale {project.name}. Run scripts/package.py --sync before building')
            project.write_text(updated, encoding='utf-8')
    return info


def command(*args, **kwargs):
    return subprocess.check_output(args, text=True, **kwargs).strip()


def copy(src, dest):
    require(src.is_file(), f'Missing runtime file {src}')
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(src, dest)
    dest.chmod(0o755)


def check_runtime_library(name):
    require(not re.match(r'^(?:lib)?(?:php(?:x|[0-9]+(?:ts)?)?|swoole)(?:[._-]|$)', name, re.I),
            f'Dynamic PHP runtime dependency {name}. Rebuild with php-builder.')


def linux_runtime(binary):
    # Only system libraries may remain. No search paths into the build machine.
    env = dict(clean_env(), LC_ALL='C')
    dynamic = command('readelf', '-d', binary, env=env)
    for name in re.findall(r'\(NEEDED\).*?\[([^\]]+)\]', dynamic):
        check_runtime_library(Path(name).name)
    command('strip', '--strip-debug', binary)
    if '(RUNPATH)' in dynamic or '(RPATH)' in dynamic:
        command('patchelf', '--remove-rpath', binary)
    loaded = command('ldd', '-r', binary, env=env, stderr=subprocess.STDOUT)
    require('not found' not in loaded and 'undefined symbol' not in loaded, loaded)
    for line in loaded.splitlines():
        if ' => /' not in line:
            continue
        name, path = line.strip().split(' => ', 1)
        check_runtime_library(name)
        path = Path(path.rsplit(' (', 1)[0]).resolve()
        require(path.is_relative_to('/usr/lib') or path.is_relative_to('/lib'), f'Unbundled dependency {line}')


def debian(stage, info, output):
    work = stage.parent / 'deb'
    tree = work / 'root'
    app = tree / 'usr/lib' / EXECUTABLE
    shutil.copytree(stage, app)
    launcher = tree / 'usr/bin' / EXECUTABLE
    launcher.parent.mkdir(parents=True)
    launcher.symlink_to('../lib/' + EXECUTABLE + '/' + EXECUTABLE)
    share = tree / 'usr/share'
    desktop = share / 'applications' / (info['id'] + '.desktop')
    desktop.parent.mkdir(parents=True)
    desktop.write_text(f"""[Desktop Entry]
Type=Application
Name={info['name']}
Exec={EXECUTABLE}
Icon={info['id']}
Terminal=false
Categories=Development;Utility;
StartupNotify=true
""", encoding='utf-8')
    icon = share / 'icons/hicolor/256x256/apps' / (info['id'] + '.png')
    icon.parent.mkdir(parents=True)
    shutil.copyfile(ROOT / 'ui/assets/logo.png', icon)
    if shutil.which('desktop-file-validate'):
        command('desktop-file-validate', desktop)
    (work / 'debian').mkdir()
    control = (f"Package: {EXECUTABLE}\nVersion: {info['version']}\nArchitecture: "
               f"{command('dpkg', '--print-architecture')}\nSection: devel\nPriority: optional\n"
               f"Maintainer: {os.environ.get('DEB_MAINTAINER', info['name'])}\n"
               "Description: TypePHP desktop environment manager\n")
    (work / 'debian/control').write_text(f'Source: {EXECUTABLE}\n\n' + control)
    (tree / 'DEBIAN').mkdir()
    deps = command('dpkg-shlibdeps', '--warnings=2', '-O', app / EXECUTABLE, cwd=work)
    require(deps.startswith('shlibs:Depends=') and 'libwebkit2gtk-4.1' in deps and 'libgtk-3' in deps, f'Missing Debian dependencies {deps}')
    (tree / 'DEBIAN/control').write_text(control + 'Depends: ' + deps.split('=', 1)[1] + '\n')
    package = output.with_suffix('.deb')
    command('dpkg-deb', '--root-owner-group', '-Zgzip', '-z6', '--build', tree, package)
    check = work / 'extracted'
    command('dpkg-deb', '-x', package, check)
    smoke(check / 'usr/bin' / EXECUTABLE, info)
    return package


def windows_sdk(dirs):
    require(ARCH == 'x86_64', 'Windows requires the x64 SDK')
    require(len(dirs) == 1, 'Supply exactly one --runtime-dir pointing to the extracted TypePHP Compiler SDK')
    sdk = dirs[0].resolve(strict=True)
    for name in ('php8ts.dll', 'phpx.dll', 'ext/php_sockets.dll', 'ext/php_swoole.dll',
                 'phpx/include/typephp_std_container.h', 'phpx/lib/phpx.lib', 'tpc.exe', 'php.exe'):
        require((sdk / name).is_file(), f'Incompatible TypePHP Windows x64 ZTS SDK, missing {name}')
    require(b'NativeContainerSlot' in (sdk / 'phpx/include/typephp_std_container.h').read_bytes(),
            'Update the TypePHP SDK. PHPX lacks NativeContainerSlot.')
    return sdk


def windows_runtime(binary, dirs, certificate):
    sdk = windows_sdk(dirs)
    # Take the complete PHP ABI from one SDK. Never mix DLLs found on PATH.
    loader = ROOT / 'sdk/windows/WebView2Loader.dll'
    copy(loader, binary.parent / loader.name)
    for name in ('php8ts.dll', 'phpx.dll', 'ext/php_sockets.dll', 'ext/php_swoole.dll'):
        copy(sdk / name, binary.parent / name)
    (binary.parent / 'php.ini').write_text('extension_dir="./ext/"\nextension=php_sockets.dll\nextension=php_swoole.dll\n', encoding='ascii')
    if (sdk / 'licenses').is_dir():
        shutil.copytree(sdk / 'licenses', binary.parent / 'licenses/compiler', dirs_exist_ok=True)
    for name in ('license.txt', 'LICENSE'):
        if (sdk / name).is_file():
            dest = binary.parent / 'licenses/compiler' / name
            dest.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(sdk / name, dest)
    system32 = Path(os.environ['SystemRoot']) / 'System32'
    pending = [binary, *binary.parent.rglob('*.dll')]
    while pending:
        image = pending.pop()
        output = command('dumpbin', '/nologo', '/dependents', image)
        for name in re.findall(r'^\s*([\w.+-]+\.dll)\s*$', output, re.I | re.M):
            dest = binary.parent / name
            if dest.exists() or name.lower().startswith(('api-ms-', 'ext-ms-')):
                continue
            # php.ini has already loaded this dependency from ext/ before Swoole.
            if image.name.lower() == 'php_swoole.dll' and name.lower() == 'php_sockets.dll':
                continue
            src = next((d / name for d in (sdk, sdk / 'ext') if (d / name).is_file()), None)
            if src:
                copy(src, dest)
                pending.append(dest)
            else:
                require((system32 / name).is_file(), f'Unresolved {name} from {image.name}')
    if certificate:
        command('signtool', 'sign', '/sha1', certificate, '/fd', 'SHA256', binary)
        command('signtool', 'verify', '/pa', binary)


def mac_runtime(binary, source, info, dirs, identity):
    contents = binary.parents[1]
    app = contents.parent
    frameworks = contents / 'Frameworks'
    frameworks.mkdir()
    minimum = (11, 0, 0)
    manifest = {
        'CFBundleName': info['name'], 'CFBundleDisplayName': info['name'],
        'CFBundleIdentifier': info['id'], 'CFBundleExecutable': EXECUTABLE,
        'CFBundleShortVersionString': info['version'], 'CFBundleVersion': info['version'],
        'CFBundlePackageType': 'APPL', 'CFBundleInfoDictionaryVersion': '6.0',
        'CFBundleDevelopmentRegion': 'zh_CN',
        'NSPrincipalClass': 'NSApplication', 'NSHighResolutionCapable': True,
    }
    pending = [(source, binary, [])]
    copied = {}
    while pending:
        original, target, inherited = pending.pop()
        def resolve(path):
            return Path(path.replace('@loader_path', str(original.parent))
                        .replace('@executable_path', str(source.parent)))

        commands = command('otool', '-l', original)
        # Every bundled dylib must be loadable on the advertised minimum OS.
        versions = re.findall(r'(?m)^\s*minos\s+([0-9]+(?:\.[0-9]+){0,2})\s*$', commands)
        versions += re.findall(r'cmd LC_VERSION_MIN_MACOSX\s+cmdsize \d+\s+version ([0-9.]+)', commands)
        require(versions, f'Missing macOS deployment target for {original}')
        for version in versions:
            parts = tuple(map(int, version.split('.')))
            minimum = max(minimum, parts + (0,) * (3 - len(parts)))
        rpaths = re.findall(r'cmd LC_RPATH\s+cmdsize \d+\s+path (.*?) \(offset', commands)
        search = [resolve(path) for path in rpaths] + inherited
        for path in rpaths:
            command('install_name_tool', '-delete_rpath', path, target)
        lines = command('otool', '-L', original).splitlines()
        if target != binary:
            command('install_name_tool', '-id', '@loader_path/' + target.name, target)
        for line in lines[1 if target == binary else 2:]:
            dep = line.strip().split(' (compatibility version')[0]
            check_runtime_library(Path(dep).name)
            if dep.startswith(('/usr/lib/', '/System/Library/')):
                continue
            paths = [p / dep[7:] for p in search] if dep.startswith('@rpath/') else [resolve(dep)]
            paths.extend(folder / Path(dep).name for folder in dirs)
            lib = next((p.resolve() for p in paths if p.is_file()), None)
            require(lib, f'Unresolved {dep} from {original}')
            name = Path(dep).name
            require(copied.get(name, lib) == lib, f'Conflicting dylib {name}')
            if name not in copied:
                copied[name] = lib
                copy(lib, frameworks / name)
                pending.append((lib, frameworks / name, search))
            prefix = '@executable_path/../Frameworks/' if target == binary else '@loader_path/'
            command('install_name_tool', '-change', dep, prefix + name, target)
    manifest['LSMinimumSystemVersion'] = '.'.join(map(str, minimum if minimum[2] else minimum[:2]))
    (contents / 'Info.plist').write_bytes(plistlib.dumps(manifest))
    flags = ['--options', 'runtime', '--timestamp'] if identity != '-' else []
    for item in [*sorted(frameworks.iterdir()), app]:
        command('codesign', '--force', '--sign', identity, *flags, item)
    command('codesign', '--verify', '--deep', '--strict', app)
    return app


def archive(stage, path):
    with zipfile.ZipFile(path, 'w', compression=zipfile.ZIP_DEFLATED) as z:
        for file in sorted(stage.rglob('*')):
            if file.is_file():
                z.write(file, file.relative_to(stage).as_posix())


def publish(args, info):
    require(SYSTEM in ('macos', 'linux', 'windows'), 'Unsupported OS')
    require(not args.deb or SYSTEM == 'linux', '--deb requires Linux')
    require(not args.app or SYSTEM == 'macos', '--app requires macOS')
    require(not args.identity or SYSTEM == 'macos', '--identity requires macOS')
    require(not args.certificate or SYSTEM == 'windows', '--certificate requires Windows')
    require(not args.notary_profile or (args.identity and args.identity != '-'), 'Notarization requires a signing identity')
    binary = args.binary.resolve(strict=True)
    require(b'EMBEDDED_SELFTEST=' in binary.read_bytes(), 'Rebuild with embedded vendor and UI')
    require(b'TYPEPHP_RELEASE_INFO' in binary.read_bytes(), 'Rebuild this app before packaging')
    dest = args.output.resolve()
    dest.mkdir(parents=True, exist_ok=True)
    label = f"{EXECUTABLE}-{info['version']}-{SYSTEM}-{ARCH}"
    with tempfile.TemporaryDirectory(dir=dest, prefix='.staging-') as tmp:
        stage = Path(tmp) / 'payload'
        exe = stage / entry(info)
        copy(binary, exe)
        notices = (exe.parents[1] / 'Resources' if SYSTEM == 'macos' else stage) / 'licenses'
        notices.mkdir(parents=True)
        shutil.copyfile(ROOT / 'LICENSE', notices / 'typephp-box.txt')
        shutil.copyfile(gui_sdk(ROOT) / 'LICENSE', notices / 'typephp-gui.txt')
        shutil.copyfile(ROOT / 'ui/vendor/LICENSE.jquery.txt', notices / 'jquery.txt')
        if SYSTEM != 'windows':
            require(args.php_source and args.phpx_source, 'Provide --php-source and --phpx-source for runtime notices')
            for name, source in [('php', args.php_source), ('swoole', args.php_source / 'ext/swoole'),
                                 ('phpx', args.phpx_source)]:
                shutil.copyfile(source / 'LICENSE', notices / (name + '.txt'))
        if SYSTEM == 'linux':
            linux_runtime(exe)
        elif SYSTEM == 'windows':
            windows_runtime(exe, args.runtime_dir, args.certificate)
        else:
            app = mac_runtime(exe, binary, info, args.runtime_dir, args.identity or '-')
        smoke(exe, info)
        output = Path(tmp) / (label + '.zip')
        if args.notary_profile:
            command('ditto', '-c', '-k', '--keepParent', app, output)
            command('xcrun', 'notarytool', 'submit', output, '--keychain-profile', args.notary_profile, '--wait')
            command('xcrun', 'stapler', 'staple', app)
            command('xcrun', 'stapler', 'validate', app)
        artifacts = [output]
        if args.deb:
            artifacts.append(debian(stage, info, output))
        (stage / 'release.json').write_text(json.dumps({'app': info, 'system': SYSTEM, 'arch': ARCH},
                                                       indent=2) + '\n', encoding='utf-8')
        archive(stage, output)
        if args.app:
            require(not args.app.exists(), f'Output already exists: {args.app}')
            shutil.copytree(app, args.app)
        sums = Path(tmp) / (label + '.sha256')
        sums.write_text(''.join(f'{digest(p)}  {p.name}\n' for p in artifacts), encoding='ascii', newline='\n')
        if args.sign_key:
            for artifact in list(artifacts):
                signature = Path(str(artifact) + '.sig')
                command('openssl', 'dgst', '-sha256', '-sign', args.sign_key, '-out', signature, artifact)
                artifacts.append(signature)
        for artifact in [*artifacts, sums]:
            target = dest / artifact.name
            artifact.replace(target)
            print(target)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    actions = parser.add_mutually_exclusive_group(required=True)
    actions.add_argument('--check', action='store_true', help='Validate manifest and all three project files')
    actions.add_argument('--sync', action='store_true', help='Sync the three project files before compiling')
    actions.add_argument('--binary', type=Path, help='Trusted native build of this checkout')
    parser.add_argument('--output', type=Path, default=ROOT / 'dist')
    parser.add_argument('--runtime-dir', action='append', type=Path, default=[])
    parser.add_argument('--php-source', type=Path, help='Prepared php-src containing ext/swoole')
    parser.add_argument('--phpx-source', type=Path, help='PHPX sources used by php-builder')
    parser.add_argument('--deb', action='store_true')
    parser.add_argument('--app', type=Path, help='Also export the .app to a new directory')
    parser.add_argument('--identity', help='macOS codesign identity (default ad hoc)')
    parser.add_argument('--notary-profile', help='Submit the signed macOS bundle to Apple and staple the ticket')
    parser.add_argument('--certificate', help='Windows signing certificate thumbprint')
    parser.add_argument('--sign-key', type=Path, help='PEM signing key for detached archive signatures')
    args = parser.parse_args()
    info = metadata(sync=args.sync)
    print(info)
    if args.binary:
        if SYSTEM != 'windows':
            os.umask(0o022)
        publish(args, info)


if __name__ == '__main__':
    try:
        main()
    except (ValueError, OSError, subprocess.SubprocessError) as error:
        sys.exit(str(error))
