import os
import pathlib
import tempfile
import unittest
from types import SimpleNamespace
from track import analyze, hand_points
from model import verify_model


def synthetic_clip(path, seconds=2, size=(320, 180)):
    import cv2
    import numpy as np
    writer = cv2.VideoWriter(str(path), cv2.VideoWriter_fourcc(*'mp4v'), 24, size)
    if not writer.isOpened():
        raise RuntimeError('synthetic_encoder_unavailable')
    for i in range(round(seconds * 24)):
        image = np.zeros((size[1], size[0], 3), dtype=np.uint8)
        x = 20 + i
        if seconds > 5:
            x = 20 + i // 24
        for row in range(5):
            for col in range(5):
                cv2.rectangle(image, (x + col * 10, 60 + row * 10), (x + col * 10 + 9, 60 + row * 10 + 9), (230, 230, 230) if (row + col) % 2 else (40, 160, 220), -1)
        writer.write(image)
    writer.release()


class TrackingTests(unittest.TestCase):
    def test_landmarks_require_all_21_points_inside_frame_before_rounding(self):
        points = [SimpleNamespace(x=0.2, y=0.3) for _ in range(21)]
        self.assertEqual(len(hand_points(points)), 21)
        self.assertIsNone(hand_points(points[:20]))
        for value in (-0.000001, 1.000001, float('nan')):
            self.assertIsNone(hand_points([SimpleNamespace(x=value, y=0.3)] + points[1:]))

    def test_object_moves_with_synthetic_target(self):
        with tempfile.TemporaryDirectory() as folder:
            path = pathlib.Path(folder) / 'synthetic.mp4'
            synthetic_clip(path)
            result = analyze({'kind': 'object', 'root': folder, 'video': str(path), 'options': {'start_ms': 0, 'box': {'x': 20/320, 'y': 60/180, 'w': 50/320, 'h': 50/180}}})
            self.assertEqual(len(result['samples']), 10)
            boxes = [sample['box'] for sample in result['samples'] if sample['box']]
            self.assertGreaterEqual(len(boxes), 8)
            self.assertGreater(boxes[-1][0], boxes[0][0] + 0.07)
            self.assertTrue(all(not sample['both'] and not sample['hands'] for sample in result['samples']))

    def test_actual_hand_model_runs_on_synthetic_non_hand_video(self):
        with tempfile.TemporaryDirectory() as folder:
            path = pathlib.Path(folder) / 'synthetic.mp4'
            synthetic_clip(path)
            result = analyze({'kind': 'hands', 'root': folder, 'video': str(path), 'model': os.environ.get('WORKFORCE_TRACKING_MODEL', '/opt/workforce-tracking/hand_landmarker.task')})
            self.assertEqual(len(result['samples']), 10)
            self.assertTrue(all(not sample['both'] and not sample['hands'] for sample in result['samples']))

    def test_private_root_and_model_integrity_guards(self):
        with tempfile.TemporaryDirectory() as folder:
            base = pathlib.Path(folder)
            (base / 'private').mkdir()
            path = base / 'outside.mp4'
            synthetic_clip(path)
            with self.assertRaises(ValueError):
                analyze({'kind': 'object', 'root': str(base / 'private'), 'video': str(path)})
            model = base / 'invalid.task'
            model.write_bytes(b'synthetic-invalid-model')
            with self.assertRaises(ValueError):
                verify_model(model)


if __name__ == '__main__':
    unittest.main()
