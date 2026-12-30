"""Offline packaging and upgrade tests. Uses temporary roots and synthetic app files."""
import json
import os
import plistlib
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch
import zipfile

BASE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(BASE / 'scripts'))
import install
import package
from release_common import ARCH, SYSTEM, digest, entry


class ReleaseTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory(prefix='Box release test ')
        self.addCleanup(tmp.cleanup)
        self.base = Path(tmp.name)
        self.root = self.base / 'managed'
        self.root.mkdir()
        self.info = package.metadata()
        self.app = install.Releases(self.root)
        mock = patch.object(install, 'smoke')
        self.probe = mock.start()
        self.addCleanup(mock.stop)

    def bundle(self, tag, system=SYSTEM, extra=None):
        info = dict(self.info, version=tag)
        path = self.base / (tag + '.zip')
        with zipfile.ZipFile(path, 'w') as z:
            z.writestr('release.json', json.dumps({'app': info, 'system': system, 'arch': ARCH}))
            z.writestr(entry(info).as_posix(), 'fixture ' + tag)
            if extra:
                z.writestr(extra, 'unexpected')
        return path

    def deploy(self, tag, **kwargs):
        path = self.bundle(tag, **kwargs)
        self.app.install(path, digest(path))

    def test_project_version(self):
        (self.base / 'ui').mkdir()
        manifest = dict(self.info, version='2.1.3')
        (self.base / 'ui/release.json').write_text(json.dumps(manifest))
        for name in ('linux', 'macos', 'windows'):
            p = BASE / f'project.{name}.yml'
            shutil.copyfile(p, self.base / p.name)
        with self.assertRaises(ValueError):
            package.metadata(self.base)
        package.metadata(self.base, sync=True)
        self.assertEqual(package.metadata(self.base), manifest)

    def test_dynamic_php_rejected(self):
        for name in ('libphp.so', 'libphpx.so.1', 'libphp.dylib', 'php8ts.dll', 'phpx.dll', 'swoole.so'):
            with self.assertRaisesRegex(ValueError, 'php-builder'):
                package.check_runtime_library(name)
        package.check_runtime_library('libwebkit2gtk-4.1.so.0')
        package.check_runtime_library('WebView2Loader.dll')

    def test_windows_imports(self):
        sdk = self.base / 'sdk'
        sdk.mkdir()
        exe = self.root / 'typephp-box.exe'
        exe.touch()
        (sdk / 'windows').mkdir()
        (sdk / 'windows/WebView2Loader.dll').touch()
        (sdk / 'ext').mkdir()
        for name in ('php8ts.dll', 'phpx.dll', 'ext/php_swoole.dll', 'ext/php_unused.dll'):
            (sdk / name).touch()
        (sdk / 'phpx/lib').mkdir(parents=True)
        (sdk / 'phpx/include').mkdir()
        header = sdk / 'phpx/include/typephp_std_container.h'
        for name in ('tpc.exe', 'php.exe', 'phpx/lib/phpx.lib', 'ext/php_sockets.dll'):
            (sdk / name).touch()
        header.touch()
        def imports(*args):
            return '  php_sockets.dll\n  extra.dll' if args[-1].name == 'php_swoole.dll' else ''
        with patch.object(package, 'ROOT', self.base), patch.object(package, 'ARCH', 'x86_64'), \
             patch.object(package, 'command', side_effect=imports), \
             patch.dict(os.environ, SystemRoot=str(self.base)):
            with self.assertRaisesRegex(ValueError, 'exactly one'):
                package.windows_sdk([sdk, self.root])
            with self.assertRaisesRegex(ValueError, 'NativeContainerSlot'):
                package.windows_sdk([sdk])
            header.write_text('class NativeContainerSlot')
            with self.assertRaisesRegex(ValueError, 'extra.dll'):
                package.windows_runtime(exe, [sdk], None)
            (sdk / 'extra.dll').touch()
            package.windows_runtime(exe, [sdk], None)
            self.assertTrue((self.root / 'extra.dll').is_file())
            self.assertTrue((self.root / 'ext/php_sockets.dll').is_file())
            self.assertFalse((self.root / 'php_sockets.dll').exists())
            self.assertFalse((self.root / 'ext/php_unused.dll').exists())
            ini = (self.root / 'php.ini').read_text()
            self.assertLess(ini.index('extension=php_sockets.dll'), ini.index('extension=php_swoole.dll'))
            self.assertFalse((self.root / 'php.exe').exists())
            self.assertFalse((self.root / 'tpc.exe').exists())

    def test_mac_nested_libraries(self):
        exe = self.root / entry(self.info, 'macos')
        exe.parent.mkdir(parents=True)
        exe.touch()
        for name in ('first.dylib', 'second.dylib'):
            (self.base / name).touch()
        def commands(*args):
            if args[:2] == ('otool', '-l'):
                if args[2].name == 'original':
                    return 'cmd LC_VERSION_MIN_MACOSX\n cmdsize 16\n version 12.0'
                return 'cmd LC_BUILD_VERSION\n minos ' + ('15.2.1' if args[2].name == 'second.dylib' else '14.0')
            if args[:2] == ('otool', '-L'):
                name = args[2].name
                if name == 'original':
                    return 'app:\n @rpath/first.dylib'
                if name == 'first.dylib':
                    return 'first:\n first.dylib\n @loader_path/second.dylib'
                return 'second:\n second.dylib\n /usr/lib/libSystem.dylib'
            return ''
        with patch.object(package, 'command', side_effect=commands) as tool:
            app = package.mac_runtime(exe, self.base / 'original', self.info, [self.base], '-')
            plist = plistlib.loads((app / 'Contents/Info.plist').read_bytes())
            self.assertEqual(plist['CFBundleShortVersionString'], self.info['version'])
            self.assertEqual(plist['LSMinimumSystemVersion'], '15.2.1')
            self.assertTrue((app / 'Contents/Frameworks/second.dylib').is_file())
            tool.assert_called_with('codesign', '--verify', '--deep', '--strict', app)

    def test_rollback_and_uninstall(self):
        keep = self.root / 'unrelated'
        keep.write_text('do not delete')
        self.deploy('1.0.9')
        self.deploy('1.0.10')
        with self.assertRaises(ValueError):
            self.deploy('1.0.8')
        self.app = install.Releases(self.root)
        self.app.rollback()
        self.assertEqual(install.Releases(self.root).data['active'], '1.0.9')
        self.app.uninstall()
        self.assertEqual(list(self.root.iterdir()), [keep])

    def test_failed_package_leaves_active_intact(self):
        self.deploy('1.2.0')
        before = self.app.state.read_bytes()
        with self.assertRaises(ValueError):
            self.app.install(self.bundle('1.2.1'), '0' * 64)
        with self.assertRaises(ValueError):
            self.deploy('1.2.1', system='other')
        for name in ['../escape', '/outside', 'C:/outside', '..\\outside']:
            with self.assertRaises(ValueError):
                self.deploy('1.2.1', extra=name)
        self.probe.assert_called_once()
        self.probe.side_effect = ValueError('thread self-test failed')
        with self.assertRaisesRegex(ValueError, 'thread self-test failed'):
            self.deploy('1.2.1')
        self.assertFalse((self.root / '1.2.1').exists())
        self.assertEqual(self.app.state.read_bytes(), before)
        self.app.checked('1.2.0')

    def test_failed_activation_and_changed_files(self):
        self.deploy('1.0.0')
        with patch.object(self.app, 'activate', side_effect=OSError('write failed')):
            with self.assertRaises(OSError):
                self.deploy('1.0.1')
        self.assertEqual(install.Releases(self.root).data['active'], '1.0.0')
        self.deploy('1.0.1')
        (self.root / '1.0.0' / entry(self.info)).write_text('unexpected')
        with self.assertRaises(ValueError):
            self.app.rollback()
        self.assertEqual(install.Releases(self.root).data['active'], '1.0.1')

    @unittest.skipUnless(shutil.which('openssl'), 'OpenSSL required for signature tests')
    def test_detached_signature(self):
        key, pub, sig = (self.base / n for n in ('key.pem', 'pub.pem', 'test.sig'))
        path = self.bundle('1.0.0')
        def openssl(*args):
            subprocess.run(['openssl', *args], check=True, capture_output=True)
        openssl('genpkey', '-algorithm', 'EC', '-pkeyopt', 'ec_paramgen_curve:P-256', '-out', key)
        openssl('pkey', '-in', key, '-pubout', '-out', pub)
        openssl('dgst', '-sha256', '-sign', key, '-out', sig, path)
        self.app.install(path, public_key=pub, signature=sig)
        with self.assertRaises(subprocess.CalledProcessError):
            self.app.install(self.bundle('1.0.1'), public_key=pub, signature=sig)
        self.probe.assert_called_once()


if __name__ == '__main__':
    unittest.main()
