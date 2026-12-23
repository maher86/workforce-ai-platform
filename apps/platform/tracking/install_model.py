"""Build-time only: download a pinned official model. Never called by report requests."""
import pathlib
import sys
import urllib.request
from model import MODEL_URL, verify_model

target = pathlib.Path(sys.argv[1])
target.parent.mkdir(parents=True, exist_ok=True)
with urllib.request.urlopen(MODEL_URL, timeout=90) as response:
    if response.url != MODEL_URL:
        raise RuntimeError('unexpected_model_origin')
    data = response.read(16 * 1024 * 1024 + 1)
if not 0 < len(data) <= 16 * 1024 * 1024:
    raise ValueError('model_size')
temporary = target.with_suffix('.download')
try:
    temporary.write_bytes(data)
    verify_model(temporary)
    temporary.replace(target)
finally:
    temporary.unlink(missing_ok=True)
print('Pinned hand-landmarker model verified.')
