"""Private bounded CPU tracking. No networking, persistence, or work/completion claims."""
import json
import math
import os
import pathlib
import sys
import time

os.environ.setdefault('OMP_NUM_THREADS', '1')
os.environ.setdefault('OPENBLAS_NUM_THREADS', '1')
os.environ.setdefault('OPENCV_FFMPEG_CAPTURE_OPTIONS', 'threads;1')
STEP_MS = 200


def hand_points(landmarks):
    if len(landmarks) != 21:
        return None
    points = [[float(p.x), float(p.y)] for p in landmarks]
    if any(not math.isfinite(v) or v < 0 or v > 1 for p in points for v in p):
        return None
    return [[round(x, 5), round(y, 5)] for x, y in points]


def hand_detector(model):
    from harden_runtime import verify
    verify()
    import mediapipe as mp
    from mediapipe.tasks.python import BaseOptions, vision
    from model import verify_model
    verify_model(pathlib.Path(model))
    options = vision.HandLandmarkerOptions(
        base_options=BaseOptions(model_asset_path=model, delegate=BaseOptions.Delegate.CPU),
        running_mode=vision.RunningMode.VIDEO, num_hands=2,
        min_hand_detection_confidence=0.65, min_hand_presence_confidence=0.65,
        min_tracking_confidence=0.6,
    )
    return mp, vision.HandLandmarker.create_from_options(options)


def capture(cv2, path):
    if hasattr(cv2, 'CAP_PROP_N_THREADS'):
        cap = cv2.VideoCapture(str(path), cv2.CAP_FFMPEG, [cv2.CAP_PROP_N_THREADS, 1])
    else:
        cap = cv2.VideoCapture(str(path), cv2.CAP_FFMPEG)
    if not cap.isOpened():
        raise ValueError('video_unavailable')
    return cap


def analyze(command):
    import cv2
    cv2.setNumThreads(1)
    root = pathlib.Path(command['root']).resolve(strict=True)
    path = pathlib.Path(command['video']).resolve(strict=True)
    if not path.is_relative_to(root) or not path.is_file() or path.stat().st_size > 32 * 1024 * 1024:
        raise ValueError('private_video_required')
    kind = command['kind']
    if kind not in ('hands', 'object'):
        raise ValueError('invalid_mode')
    cap = capture(cv2, path)
    detector = None
    started = time.monotonic()
    try:
        fps = cap.get(cv2.CAP_PROP_FPS)
        count = cap.get(cv2.CAP_PROP_FRAME_COUNT)
        width, height = cap.get(cv2.CAP_PROP_FRAME_WIDTH), cap.get(cv2.CAP_PROP_FRAME_HEIGHT)
        if not all(math.isfinite(v) for v in (fps, count, width, height)) or not (0 < fps <= 30 and 0 < count <= 1802 and 0 < width <= 1280 and 0 < height <= 1280 and width * height <= 1280 * 720):
            raise ValueError('bounded_playback_required')
        duration = round(1000 * count / fps)
        if not 0 < duration <= 60100:
            raise ValueError('duration_limit')
        scale = min(1, 480 / max(width, height))
        size = (max(1, round(width * scale)), max(1, round(height * scale)))
        tracker = None
        start_ms = 0
        if kind == 'hands':
            mp, detector = hand_detector(command['model'])
        else:
            options = command['options']
            start_ms = int(options['start_ms'])
            box = options['box']
            if not 0 <= start_ms < duration or not all(math.isfinite(float(box[k])) for k in ('x', 'y', 'w', 'h')) or box['x'] < 0 or box['y'] < 0 or box['w'] < 0.02 or box['h'] < 0.02 or box['x'] + box['w'] > 1.000001 or box['y'] + box['h'] > 1.000001:
                raise ValueError('invalid_selection')
            cap.set(cv2.CAP_PROP_POS_MSEC, start_ms)
            ok, seed = cap.read()
            if not ok:
                raise ValueError('seed_unavailable')
            seed = cv2.resize(seed, size)
            roi = (round(box['x'] * size[0]), round(box['y'] * size[1]), max(2, round(box['w'] * size[0])), max(2, round(box['h'] * size[1])))
            if roi[0] + roi[2] > size[0] or roi[1] + roi[3] > size[1]:
                raise ValueError('selection_outside_frame')
            tracker = cv2.TrackerCSRT_create()
            if tracker.init(seed, roi) is False:
                raise ValueError('tracker_initialization_failed')
            cap.set(cv2.CAP_PROP_POS_FRAMES, 0)
        samples = []
        decoded = -1
        frame = None
        lost = False
        for t in range(0, duration, STEP_MS):
            if time.monotonic() - started > 65:
                raise TimeoutError('tracking_deadline')
            index = min(int(count) - 1, math.floor(t * fps / 1000))
            while decoded < index:
                ok, frame = cap.read()
                if not ok:
                    raise ValueError('incomplete_video')
                decoded += 1
            image = cv2.resize(frame, size)
            hands = []
            tracked_box = None
            if kind == 'hands':
                rgb = cv2.cvtColor(image, cv2.COLOR_BGR2RGB)
                detected = detector.detect_for_video(mp.Image(image_format=mp.ImageFormat.SRGB, data=rgb), t)
                hands = [points for landmarks in detected.hand_landmarks if (points := hand_points(landmarks)) is not None][:2]
            elif t >= start_ms and not lost:
                ok, roi = tracker.update(image)
                x, y, w, h = roi
                if ok and all(math.isfinite(v) for v in roi) and x >= 0 and y >= 0 and w > 0 and h > 0 and x + w <= size[0] and y + h <= size[1]:
                    tracked_box = [round(x / size[0], 5), round(y / size[1], 5), round(w / size[0], 5), round(h / size[1], 5)]
                else:
                    lost = True
            samples.append({'t': t, 'hands': hands, 'box': tracked_box, 'both': len(hands) == 2})
        return {'schema': 'tracking-v1', 'kind': kind, 'duration_ms': duration, 'step_ms': STEP_MS, 'samples': samples}
    finally:
        cap.release()
        if detector is not None:
            detector.close()


def main():
    if len(sys.argv) == 3 and sys.argv[1] == '--health':
        import cv2
        if not hasattr(cv2, 'TrackerCSRT_create'):
            raise ValueError('tracker_unavailable')
        _, detector = hand_detector(sys.argv[2])
        detector.close()
        return
    raw = sys.stdin.buffer.read(8193)
    if len(raw) > 8192:
        raise ValueError('input_limit')
    result = analyze(json.loads(raw))
    output = json.dumps(result, allow_nan=False, separators=(',', ':'))
    if len(output.encode()) > 393216:
        raise ValueError('output_limit')
    sys.stdout.write(output)


if __name__ == '__main__':
    try:
        main()
    except Exception:
        # Never print paths, video contents, user labels, or raw decoder output.
        sys.stderr.write('tracking_unavailable\n')
        sys.exit(1)
