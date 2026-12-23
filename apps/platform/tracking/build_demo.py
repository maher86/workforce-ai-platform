"""Make an explicitly composited, public-fixture-only demo; no employee data."""
import hashlib
import json
import math
import pathlib
import subprocess
import sys
import time
import cv2
import numpy as np
from track import analyze

source = pathlib.Path(sys.argv[1]).resolve(strict=True)
output = pathlib.Path(sys.argv[2]).resolve(strict=True)
if hashlib.sha256(source.read_bytes()).hexdigest() != '57c10fb1eb76639edf43e9675213dcc495c51851e32a3592cacaa9437be4f37e':
    raise ValueError('official_public_fixture_required')
cap = cv2.VideoCapture(str(source))
raw = output / 'composite.mp4'
writer = cv2.VideoWriter(str(raw), cv2.VideoWriter_fourcc(*'mp4v'), 25, (960, 540))
if not writer.isOpened():
    raise RuntimeError('encoder_unavailable')
for frame_index in range(100):
    ok, frame = cap.read()
    if not ok:
        raise RuntimeError('sample_incomplete')
    small = cv2.resize(frame, (310, 540))
    canvas = np.full((540, 960, 3), (38, 29, 21), dtype=np.uint8)
    canvas[:, 85:395] = small
    canvas[:, 565:875] = cv2.flip(small, 1)
    x = 440 + round(45 * math.sin(frame_index / 35))
    y = 64
    for row in range(8):
        for col in range(8):
            color = (15, 100, 245) if (row + col) % 2 else (245, 245, 245)
            cv2.rectangle(canvas, (x + col * 10, y + row * 10), (x + col * 10 + 9, y + row * 10 + 9), color, -1)
    writer.write(canvas)
writer.release()
cap.release()
video = output / 'demo.mp4'
subprocess.run(['ffmpeg', '-nostdin', '-v', 'error', '-y', '-threads', '1', '-filter_threads', '1', '-i', str(raw), '-r', '24', '-c:v', 'libx264', '-threads', '1', '-preset', 'ultrafast', '-crf', '21', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', str(video)], check=True, timeout=30)
runs = []
started = time.monotonic()
for index, kind in enumerate(('hands', 'object')):
    options = {} if kind == 'hands' else {'start_ms': 0, 'box': {'x': 440/960, 'y': 64/540, 'w': 80/960, 'h': 80/540}, 'label': 'هدف تجريبي · Demo target'}
    result = analyze({'kind': kind, 'root': str(output), 'video': str(video), 'model': '/opt/workforce-tracking/hand_landmarker.task', 'options': options})
    covered = sum(min(result['step_ms'], result['duration_ms'] - sample['t']) for sample in result['samples'] if sample['both'])
    result['coverage_percent'] = math.floor(10000 * covered / result['duration_ms']) / 100 if kind == 'hands' else None
    result['accepted'] = covered * 100 >= result['duration_ms'] * 80 if kind == 'hands' else None
    runs.append({'id': index + 1, 'kind': kind, 'status': 'completed', 'options': options, 'result': result, 'failure_code': None})
demo = {'runs': runs, 'sourceUrl': 'https://github.com/tensorflow/tfjs-models/blob/master/hand-pose-detection/test_data/asl_hand.25fps.mp4', 'sourceName': 'TensorFlow.js public hand-pose test video', 'duration': 4, 'seconds': round(time.monotonic() - started, 3)}
(output / 'demo.json').write_text(json.dumps(demo, ensure_ascii=False, allow_nan=False), encoding='utf8')
print(json.dumps({'seconds': demo['seconds'], 'hands_coverage_percent': runs[0]['result']['coverage_percent'], 'object_frames': sum(sample['box'] is not None for sample in runs[1]['result']['samples']), 'samples_per_mode': len(runs[0]['result']['samples']), 'composited_public_fixture': True}))
