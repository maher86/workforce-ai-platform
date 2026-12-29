import assert from 'node:assert/strict';
import test from 'node:test';
import {
    publicAppDownloadUrl,
    copyAppDownload,
    shareAppDownload,
} from '../../resources/js/lib/app-download.ts';

await test('download QR preserves the configured HTTPS installation origin without credentials', () => {
    const origin = 'https://app.synthetic.test';
    assert.equal(
        publicAppDownloadUrl('/downloads/', origin),
        `${origin}/downloads/`,
    );
    assert.equal(
        publicAppDownloadUrl(`${origin}/downloads/`, origin),
        `${origin}/downloads/`,
    );
    for (const value of [
        'http://unexpected.synthetic.test/downloads/',
        '/employee/activate#synthetic-one-use-token',
        '/downloads/?token=synthetic',
        '/downloads/#synthetic',
        'https://synthetic:credential@app.synthetic.test/downloads/',
        'javascript:alert(1)',
        'http://app.synthetic.test/downloads/',
    ])
        assert.equal(publicAppDownloadUrl(value, origin), null);
    assert.equal(publicAppDownloadUrl('/downloads/', 'invalid'), null);
    assert.equal(
        publicAppDownloadUrl(
            'https://public.synthetic.test/downloads/',
            origin,
        ),
        'https://public.synthetic.test/downloads/',
    );
});

await test('copy reports success only after the clipboard write succeeds', async () => {
    const seen = [];
    assert.equal(
        await copyAppDownload(
            'https://app.synthetic.test/downloads/',
            async (url) => {
                seen.push(url);
            },
        ),
        'copied',
    );
    assert.deepEqual(seen, ['https://app.synthetic.test/downloads/']);
    assert.equal(await copyAppDownload('synthetic', undefined), 'manual');
    assert.equal(
        await copyAppDownload('synthetic', async () => {
            throw new Error('clipboard denied');
        }),
        'manual',
    );
});

await test('native share includes only the public download URL and title; cancellation does not copy', async () => {
    const url = 'https://app.synthetic.test/downloads/';
    let copied = false;
    assert.equal(
        await shareAppDownload(
            url,
            'Employee app',
            async (data) => {
                assert.deepEqual(data, { title: 'Employee app', url });
            },
            async () => {
                copied = true;
            },
        ),
        'shared',
    );
    assert.equal(copied, false);
    const abort = new Error('cancelled');
    abort.name = 'AbortError';
    assert.equal(
        await shareAppDownload(
            url,
            'Employee app',
            async () => {
                throw abort;
            },
            async () => {
                copied = true;
            },
        ),
        'cancelled',
    );
    assert.equal(copied, false);
});

await test('unsupported or denied native sharing falls back to copy, then manual selection', async () => {
    const url = 'https://app.synthetic.test/downloads/';
    let copied;
    assert.equal(
        await shareAppDownload(
            url,
            'Employee app',
            undefined,
            async (value) => {
                copied = value;
            },
        ),
        'copied',
    );
    assert.equal(copied, url);
    assert.equal(
        await shareAppDownload(
            url,
            'Employee app',
            async () => {
                throw new Error('denied');
            },
            undefined,
        ),
        'manual',
    );
});
