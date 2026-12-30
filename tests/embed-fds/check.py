"""Compare the private CLI and standalone TypePHP Embed on the same runtime."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

here = Path(__file__).resolve().parent
cli, binary = [Path(arg).resolve(strict=True) for arg in sys.argv[1:]]
with tempfile.TemporaryDirectory(prefix='embed-fds-') as tmp:
    root = Path(tmp)
    shutil.copyfile(here / 'child.py', root / 'child.py')
    (root / 'stdin').touch()
    for label, cmd in [
        ('CLI', [cli, '-n', '-r', 'require $argv[1]; main();', here / 'main.php']),
        ('Embed', [binary]),
    ]:
        with (root / 'stdin').open() as stdin, (root / 'stdout').open('w') as out, (root / 'stderr').open('w') as err:
            subprocess.run(cmd, stdin=stdin, stdout=out, stderr=err, cwd=root, timeout=20,
                           env=dict(os.environ, PROBE_WORKER='1' if label == 'Embed' else '0'), check=True)
        rows = [json.loads(line) for line in (root / 'stdout').read_text().splitlines()]
        assert len(rows) == (2 if label == 'Embed' else 1), rows
        print('Child descriptors', label, rows)
