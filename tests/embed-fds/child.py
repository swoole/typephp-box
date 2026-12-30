"""Report only extra descriptors pointing at this test's three streams."""
import json
import os

streams = {os.stat(name).st_ino: name for name in ('stdin', 'stdout', 'stderr')}
matches = {}
for name in os.listdir('/dev/fd'):
    if not name.isdigit() or int(name) <= 2:
        continue
    try:
        st = os.fstat(int(name))
    except OSError:
        continue
    if st.st_ino in streams and os.path.samestat(st, os.stat(streams[st.st_ino])):
        matches[name] = streams[st.st_ino]
print(json.dumps(matches))
