// A frame timestamp can precede performance.now() sampled within that frame.
export function advanceWorkflowClock(
    elapsed: number,
    last: number,
    now: number,
    duration: number,
) {
    return (elapsed + Math.max(0, Math.min(now - last, 80))) % duration;
}
