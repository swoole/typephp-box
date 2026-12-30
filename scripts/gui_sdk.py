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
