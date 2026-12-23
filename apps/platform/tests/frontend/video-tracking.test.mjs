import test from 'node:test';
import assert from 'node:assert/strict';
import {
    videoViewport,
    selectionBox,
    sampleAt,
} from '../../resources/js/lib/video-tracking.ts';

void test('tracking coordinates follow portrait letterboxing and landscape resizing', () => {
    assert.deepEqual(videoViewport(400, 225, 1080, 1920), {
        left: 136.71875,
        top: 0,
        width: 126.5625,
        height: 225,
    });
    assert.deepEqual(videoViewport(400, 225, 1920, 1080), {
        left: 0,
        top: 0,
        width: 400,
        height: 225,
    });
    assert.equal(videoViewport(0, 225, 1920, 1080).width, 0);
});
void test('selection clamps all drag directions to actual image bounds', () => {
    assert.deepEqual(selectionBox([0.8, 0.9], [-0.3, 1.2]), {
        x: 0,
        y: 0.9,
        w: 0.8,
        h: 1 - 0.9,
    });
});
void test('overlay never extends tracking across a missing sample or beyond the video', () => {
    const sample = { t: 0, hands: [], box: null, both: false };
    const result = {
        duration_ms: 1000,
        step_ms: 200,
        coverage_percent: 0,
        accepted: false,
        samples: [sample],
    };
    assert.equal(sampleAt(result, 199), sample);
    assert.equal(sampleAt(result, 200), null);
    assert.equal(sampleAt(result, 1000), null);
    assert.equal(sampleAt(result, -1), null);
});
