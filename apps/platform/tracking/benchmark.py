"""Generated clips only; aggregate CPU benchmark, not accuracy or VPS certification."""
import json
import os
import pathlib
import resource
import tempfile
import time
from track import analyze
from test_track import synthetic_clip

results = []
if hasattr(os, 'sched_setaffinity'):
    os.sched_setaffinity(0, {min(os.sched_getaffinity(0))})
with tempfile.TemporaryDirectory() as folder:
    path = pathlib.Path(folder) / 'synthetic.mp4'
    synthetic_clip(path, seconds=60, size=(1280, 720))
    for kind in ('hands', 'object'):
        started = time.monotonic()
        result = analyze({'kind': kind, 'root': folder, 'video': str(path), 'model': os.environ.get('WORKFORCE_TRACKING_MODEL', '/opt/workforce-tracking/hand_landmarker.task'), 'options': {'start_ms': 0, 'box': {'x': 20/1280, 'y': 60/720, 'w': 50/1280, 'h': 50/720}}})
        results.append({'kind': kind, 'video_seconds': 60, 'width': 1280, 'height': 720, 'samples': len(result['samples']), 'seconds': round(time.monotonic()-started, 3), 'result_bytes': len(json.dumps(result).encode())})
print(json.dumps({'schema': 'tracking-benchmark-v1', 'synthetic': True, 'accuracy_sla': False, 'cases': results, 'peak_process_rss_kib': resource.getrusage(resource.RUSAGE_SELF).ru_maxrss}))
