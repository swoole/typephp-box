"""Locate the same TypePHP GUI sources for local builds and distribution."""
import os
from pathlib import Path


def gui_sdk(root):
    override = os.environ.get('TYPEPHP_GUI_HOME')
    candidates = [Path(override)] if override else [
        root / 'vendor/swoole/typephp-gui', root.parent / 'typephp-gui',
    ]
    for sdk in candidates:
        if (sdk / 'desktop.py').is_file() and (sdk / 'framework/core/Registry.php').is_file():
            return sdk.resolve()
    raise FileNotFoundError('Missing swoole/typephp-gui. Run composer install or set TYPEPHP_GUI_HOME.')


def stage_plugin_sources(root):
    """Avoid Foo.php / foo.stub.php generated header collisions on APFS and NTFS."""
    import shutil

    framework = gui_sdk(root) / 'framework'
    target = root / '.build/box-gui/framework'
    for header in ('webview/webview.h', 'core/window.h'):
        (target / header).parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(framework / header, target / header)
    for name in ('clipboard', 'dialog', 'interaction', 'notification'):
        folder = Path('plugins') / name
        (target / folder).mkdir(parents=True, exist_ok=True)
        for suffix in ('.cc', '.stub.php'):
            file = folder / (name + suffix)
            shutil.copy2(framework / file, target / file)
        source = framework / folder / (name.title() + '.php')
        shutil.copy2(source, target / folder / (name.title() + 'Plugin.php'))
