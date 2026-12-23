export type TrackingFeature = {
    enabled: boolean;
    available: boolean;
    ready: boolean;
    epoch: number;
    platform_epoch: number;
};
export type TrackingContext = {
    base: string;
    mediaId: number;
    sourceVersion: number;
    feature: TrackingFeature;
    recorded?: TrackingRun[];
};
export type Point = [number, number];
export type Box = { x: number; y: number; w: number; h: number };
export type TrackingSample = {
    t: number;
    hands: Point[][];
    box: [number, number, number, number] | null;
    both: boolean;
};
export type TrackingResult = {
    duration_ms: number;
    step_ms: number;
    coverage_percent: number | null;
    accepted: boolean | null;
    samples: TrackingSample[];
};
export type TrackingRun = {
    id: number;
    kind: 'hands' | 'object';
    status: 'queued' | 'running' | 'completed' | 'failed' | 'cancelled';
    options: { label?: string };
    result: TrackingResult | null;
    failure_code: string | null;
};

export function videoViewport(
    width: number,
    height: number,
    videoWidth: number,
    videoHeight: number,
) {
    if (!width || !height || !videoWidth || !videoHeight)
        return { left: 0, top: 0, width: 0, height: 0 };
    const ratio = Math.min(width / videoWidth, height / videoHeight);
    const w = videoWidth * ratio,
        h = videoHeight * ratio;
    return {
        left: (width - w) / 2,
        top: (height - h) / 2,
        width: w,
        height: h,
    };
}
export function selectionBox(start: Point, end: Point): Box {
    const clamp = (n: number) => Math.max(0, Math.min(1, n));
    const a = start.map(clamp),
        b = end.map(clamp);
    return {
        x: Math.min(a[0], b[0]),
        y: Math.min(a[1], b[1]),
        w: Math.abs(a[0] - b[0]),
        h: Math.abs(a[1] - b[1]),
    };
}
export function sampleAt(
    result: TrackingResult | null | undefined,
    timeMs: number,
): TrackingSample | null {
    if (!result || timeMs < 0 || timeMs >= result.duration_ms) return null;
    const sample = result.samples[Math.floor(timeMs / result.step_ms)];
    return sample && sample.t <= timeMs && timeMs < sample.t + result.step_ms
        ? sample
        : null;
}
export const handEdges = [
    [0, 1],
    [1, 2],
    [2, 3],
    [3, 4],
    [0, 5],
    [5, 6],
    [6, 7],
    [7, 8],
    [5, 9],
    [9, 10],
    [10, 11],
    [11, 12],
    [9, 13],
    [13, 14],
    [14, 15],
    [15, 16],
    [13, 17],
    [0, 17],
    [17, 18],
    [18, 19],
    [19, 20],
];

export type TrackingPoll = {
    feature: TrackingFeature;
    runs?: TrackingRun[];
    revision: string;
    pending: boolean;
    unchanged?: boolean;
};
export async function trackingRequest<T = TrackingPoll>(
    url: string,
    data?: Record<string, unknown>,
    signal?: AbortSignal,
): Promise<T> {
    const token =
        document.cookie
            .split('; ')
            .find((value) => value.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length) ?? '';
    const response = await fetch(url, {
        method: data ? 'POST' : 'GET',
        credentials: 'same-origin',
        signal,
        headers: {
            Accept: 'application/json',
            ...(data
                ? {
                      'Content-Type': 'application/json',
                      'X-XSRF-TOKEN': decodeURIComponent(token),
                  }
                : {}),
        },
        body: data ? JSON.stringify(data) : undefined,
    });
    if (!response.ok) throw new Error(String(response.status));
    return response.json() as Promise<T>;
}
