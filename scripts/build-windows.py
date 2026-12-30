"""Build and package Box with a single extracted TypePHP Compiler Windows SDK."""
import argparse
import os
from pathlib import Path
import subprocess
import sys

from package import ROOT, metadata, windows_runtime, windows_sdk
from release_common import SYSTEM, require, smoke


def build(directory):
    require(SYSTEM == 'windows', 'Run in a VS x64 developer shell')
    sdk = windows_sdk([directory])
    for filename in ('opcode_unserialize.h', 'opcode_unserialize_85.c'):
        require((sdk / 'phpx/thirdparty/opcache' / filename).is_file(),
                f'Missing PHPX decoder {filename}. See docs/bugs/windows-sdk-opcache.md')
    require((ROOT / 'vendor/autoload.php').is_file(), 'Install the locked Composer dependencies first')
    require((ROOT / 'sdk/windows/WebView2Loader.dll').is_file(), 'Fetch the WebView2 SDK first')
    jobs = str((os.cpu_count() or 1) if os.environ.get('TYPEPHP_DEDICATED_CI') == '1' else 1)
    env = dict(os.environ)
    for key in ('MAKEFLAGS', 'MFLAGS', 'GNUMAKEFLAGS', 'NINJAFLAGS', '_CL_', 'CL', 'PHPRC', 'PHP_INI_SCAN_DIR'):
        env.pop(key, None)
    env.update(PHP_HOME=str(sdk), PHPX_HOME=str(sdk / 'phpx'), PATH=str(sdk) + os.pathsep + env['PATH'],
               PHP_INI_SCAN_DIR='', PHPRC=str(sdk / 'php.ini'), CL='/MP' + jobs, BUILD_JOBS=jobs,
               CMAKE_BUILD_PARALLEL_LEVEL=jobs, PHP_COMPILER_JOBS=jobs, CARGO_BUILD_JOBS=jobs)
    subprocess.run([sdk / 'php.exe', '-n', '-r',
                    'exit(PHP_ZTS && !PHP_DEBUG && PHP_INT_SIZE === 8 && intdiv(PHP_VERSION_ID,100) === 805 ? 0 : 1);'],
                   env=env, cwd=sdk, check=True)
    out = ROOT / '.build/desktop/typephp-box/app'
    out.mkdir(parents=True, exist_ok=True)
    binary = out / 'typephp-box.exe'
    subprocess.run([sdk / 'tpc.exe', 'project.windows.yml', '--job', jobs, '--build-dir', out / 'build',
                    '--no-color', '--no-progress', '-o', binary], env=env, cwd=ROOT, check=True)
    windows_runtime(binary, [sdk], None)
    smoke(binary, metadata())
    subprocess.run([sys.executable, '-B', 'desktop.py', 'types', '--check'], cwd=ROOT, check=True)
    subprocess.run([sys.executable, '-B', 'scripts/package.py', '--binary', binary, '--runtime-dir', sdk],
                   cwd=ROOT, check=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--runtime-dir', type=Path, required=True)
    args = parser.parse_args()
    try:
        build(args.runtime_dir)
    except (ValueError, OSError, subprocess.SubprocessError) as error:
        sys.exit(str(error))
