import assert from 'node:assert/strict';
import test from 'node:test';
import { advanceWorkflowClock } from '../../resources/js/lib/workflow-clock.ts';

await test('an earlier first frame cannot select a negative story phase', () => {
    const elapsed = advanceWorkflowClock(0, 100.5, 92, 14000);
    assert.equal(elapsed, 0);
    assert.equal(Math.floor(elapsed / 3500), 0);
});

await test('delayed frames remain bounded and the story loops at its duration', () => {
    assert.equal(advanceWorkflowClock(0, 10, 5010, 14000), 80);
    assert.equal(advanceWorkflowClock(13980, 10, 50, 14000), 20);
});
