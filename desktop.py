#!/usr/bin/env python3
"""Run the GUI SDK against this application checkout."""
import os
from pathlib import Path
import sys

from scripts.gui_sdk import gui_sdk

root = Path(__file__).resolve().parent
if not (root / 'vendor/autoload.php').is_file():
    sys.exit('Run composer install --no-dev --prefer-dist before building Box.')
try:
    cli = gui_sdk(root) / 'desktop.py'
except FileNotFoundError as error:
    sys.exit(str(error))
os.execv(sys.executable, [sys.executable, '-B', str(cli), '--project', str(root), *sys.argv[1:]])
