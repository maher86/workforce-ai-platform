import { VIDEO_MAX_BYTES } from './video.ts';

export type NativeVideoBridge = {
    capture(options: {
        sessionId: string;
    }): Promise<{ token: string; bytes: number }>;
    read(options: {
        token: string;
        offset: number;
        length: number;
    }): Promise<{ base64: string }>;
    release(options: { token: string }): Promise<void>;
    cancel(options: { sessionId: string }): Promise<void>;
};

export async function captureNativeVideo(
    bridge: NativeVideoBridge,
    sessionId: string,
    signal: AbortSignal,
): Promise<File> {
    const cancel = () => {
        void bridge.cancel({ sessionId }).catch(() => undefined);
    };
    signal.addEventListener('abort', cancel, { once: true });
    let token: string | undefined;
    try {
        if (signal.aborted) throw new Error('VIDEO-CANCELLED');
        const result = await bridge.capture({ sessionId });
        token = result.token;
        if (signal.aborted) throw new Error('VIDEO-CANCELLED');
        if (
            !/^[a-zA-Z0-9-]{1,80}$/.test(token) ||
            !Number.isSafeInteger(result.bytes) ||
            result.bytes <= 0 ||
            result.bytes > VIDEO_MAX_BYTES
        )
            throw new Error('VIDEO-NATIVE-FILE');
        const chunks: Uint8Array<ArrayBuffer>[] = [];
        for (let offset = 0; offset < result.bytes;) {
            if (signal.aborted) throw new Error('VIDEO-CANCELLED');
            const length = Math.min(256 * 1024, result.bytes - offset);
            const chunk = await bridge.read({ token, offset, length });
            if (signal.aborted) throw new Error('VIDEO-CANCELLED');
            if (
                typeof chunk.base64 !== 'string' ||
                chunk.base64.length > 350000 ||
                !/^[A-Za-z0-9+/]+={0,2}$/.test(chunk.base64)
            )
                throw new Error('VIDEO-NATIVE-CHUNK');
            const binary = atob(chunk.base64);
            if (binary.length !== length) throw new Error('VIDEO-NATIVE-CHUNK');
            chunks.push(
                Uint8Array.from(binary, (character) => character.charCodeAt(0)),
            );
            offset += length;
        }
        return new File(chunks, 'work-video.mp4', { type: 'video/mp4' });
    } finally {
        signal.removeEventListener('abort', cancel);
        if (token) await bridge.release({ token }).catch(() => undefined);
    }
}
