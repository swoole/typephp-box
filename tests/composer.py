"""Mirror a local GUI package into a clean Box project without network or compilation."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
from scripts.gui_sdk import gui_sdk, stage_plugin_sources


def test(root):
    sdk = gui_sdk(ROOT)
    app = root / 'box'
    app.mkdir()
    for name in ('desktop.py', 'scripts/gui_sdk.py', 'types/desktop.d.ts'):
        (app / name).parent.mkdir(exist_ok=True)
        shutil.copy2(ROOT / name, app / name)
    for name in ('src', 'ui'):
        shutil.copytree(ROOT / name, app / name)
    for project in ROOT.glob('project.*.yml'):
        shutil.copy2(project, app)
    manifest = json.loads((ROOT / 'composer.json').read_text())
    manifest['repositories'] = [
        {'type': 'path', 'url': str(sdk), 'options': {
            'symlink': False, 'versions': {'swoole/typephp-gui': 'dev-main'}}},
        {'packagist.org': False},
    ]
    (app / 'composer.json').write_text(json.dumps(manifest))
    env = dict(os.environ, COMPOSER_HOME=str(root / 'composer'), COMPOSER_DISABLE_NETWORK='1')
    for key in ('TYPEPHP_GUI_HOME', 'COMPOSER', 'COMPOSER_VENDOR_DIR', 'COMPOSER_BIN_DIR'):
        env.pop(key, None)

    def run(*args):
        subprocess.run(args, check=True, cwd=app, env=env, stdout=subprocess.DEVNULL)

    run('composer', '--no-plugins', 'install', '--no-interaction', '--no-scripts', '--no-progress')
    installed = app / 'vendor/swoole/typephp-gui'
    assert installed.is_dir() and not installed.is_symlink()
    assert (installed / 'LICENSE').read_bytes() == (sdk / 'LICENSE').read_bytes()
    run(sys.executable, '-B', 'desktop.py', '--help')
    stage_plugin_sources(app)
    for folder in (app / '.build/box-gui/framework/plugins').iterdir():
        files = list(folder.glob('*.php'))
        assert len(files) == 2 and len({f.name.lower().replace('.stub.php', '.php') for f in files}) == 2
        source = installed / 'framework/plugins' / folder.name / (folder.name.title() + '.php')
        assert source.read_bytes() == (folder / (folder.name.title() + 'Plugin.php')).read_bytes()
    tpg = ['php', 'vendor/bin/tpg']
    template = root / 'hello'
    run(*tpg, 'init', template)
    assert not (template / 'framework').exists() and not (template / 'cpp').exists()
    for project in (app, template):
        for system in ('linux', 'macos', 'windows'):
            config = (project / f'project.{system}.yml').read_text()
            sources = config.split('sources:\n')[1].split('\n\n')[0].splitlines()
            assert f'  - vendor/swoole/typephp-gui/framework/webview/{system}' in sources
            for item in sources:
                path = item.removeprefix('  - ')
                assert ((app if path.startswith('vendor/') else project) / path).exists(), path
    if len(sys.argv) > 1:
        target = app / '.build/desktop/typephp-box/app'
        target.mkdir(parents=True)
        shutil.copy2(Path(sys.argv[1]).resolve(strict=True), target)
        run(*tpg, 'types', '--check')
        run(sys.executable, '-B', 'desktop.py', 'types', '--check')
    print('Box Composer installation passed')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='Box Composer ') as tmp:
        test(Path(tmp))
