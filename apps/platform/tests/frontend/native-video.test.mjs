import assert from 'node:assert/strict';
import test from 'node:test';
import { captureNativeVideo } from '../../resources/js/lib/native-video.ts';
import {
    validateVideoFile,
    videoTime,
    VIDEO_MAX_BYTES,
} from '../../resources/js/lib/video.ts';

await test('native video is read in bounded chunks and released after constructing immutable upload bytes', async () => {
    const bytes = Buffer.alloc(300000, 7);
    const calls = [];
    const bridge = {
        capture: async () => ({ token: 'synthetic-clip', bytes: bytes.length }),
        read: async ({ offset, length }) => {
            calls.push(length);
            return {
                base64: bytes
                    .subarray(offset, offset + length)
                    .toString('base64'),
            };
        },
        release: async ({ token }) => calls.push(token),
        cancel: async () => {},
    };
    const file = await captureNativeVideo(
        bridge,
        'session',
        new AbortController().signal,
    );
    assert.equal(file.type, 'video/mp4');
    assert.deepEqual(Buffer.from(await file.arrayBuffer()), bytes);
    assert.deepEqual(calls, [262144, 37856, 'synthetic-clip']);
});

await test('cancellation ignores a late native clip and releases its handle', async () => {
    let complete;
    const events = [];
    const controller = new AbortController();
    const pending = captureNativeVideo(
        {
            capture: () =>
                new Promise((resolve) => {
                    complete = resolve;
                }),
            read: async () => {
                throw Error('Must not read cancelled clip');
            },
            release: async () => events.push('released'),
            cancel: async () => events.push('cancelled'),
        },
        'session',
        controller.signal,
    );
    controller.abort();
    complete({ token: 'synthetic-clip', bytes: 50 });
    await assert.rejects(pending, /VIDEO-CANCELLED/);
    assert.deepEqual(events, ['cancelled', 'released']);
});

await test('partial native data cannot become an uploadable file and is released', async () => {
    let released = false;
    await assert.rejects(
        captureNativeVideo(
            {
                capture: async () => ({ token: 'synthetic-clip', bytes: 100 }),
                read: async () => ({
                    base64: Buffer.from('incomplete').toString('base64'),
                }),
                release: async () => {
                    released = true;
                },
                cancel: async () => {},
            },
            'session',
            new AbortController().signal,
        ),
        /VIDEO-NATIVE-CHUNK/,
    );
    assert.equal(released, true);
});

await test('file limits and time formatting reject empty or oversized inputs without guessing a duration', () => {
    assert.throws(
        () =>
            validateVideoFile(new File([], 'empty.mp4', { type: 'video/mp4' })),
        /VIDEO-FILE/,
    );
    assert.throws(
        () =>
            validateVideoFile({
                name: 'large.mp4',
                type: 'video/mp4',
                size: VIDEO_MAX_BYTES + 1,
            }),
        /VIDEO-FILE/,
    );
    assert.throws(
        () =>
            validateVideoFile(
                new File(['text'], 'fake.txt', { type: 'text/plain' }),
            ),
        /VIDEO-FILE/,
    );
    validateVideoFile(
        new File(['synthetic'], 'fixture.webm', { type: 'video/webm' }),
    );
    assert.equal(videoTime(59.9), '00:59');
    assert.equal(videoTime(Infinity), '00:00');
});

