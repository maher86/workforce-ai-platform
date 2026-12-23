import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import { trackingRequest, videoViewport } from '@/lib/video-tracking';
import type {
    Box,
    TrackingContext,
    TrackingFeature,
    TrackingRun,
} from '@/lib/video-tracking';

export function useVideoTracking(
    context: TrackingContext | undefined,
    video: RefObject<HTMLVideoElement | null>,
) {
    const scope = context
        ? `${context.base}:${context.mediaId}:${context.sourceVersion}:${context.feature.epoch}:${context.feature.platform_epoch}`
        : '';
    const [snapshot, setSnapshot] = useState<{
        scope: string;
        feature: TrackingFeature;
        runs: TrackingRun[];
    } | null>(null);
    const [time, setTime] = useState(0);
    const [viewport, setViewport] = useState({
        left: 0,
        top: 0,
        width: 0,
        height: 0,
    });
    const [selecting, setSelecting] = useState(false);
    const [box, setBox] = useState<Box | null>(null);
    const [label, setLabel] = useState('');
    const [handsOn, setHandsOn] = useState(true);
    const [objectOn, setObjectOn] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [refresh, setRefresh] = useState(0);
    const generation = useRef(scope);
    const retry = useRef<{ fingerprint: string; key: string } | null>(null);
    useEffect(() => {
        generation.current = scope;
    }, [scope]);
    const active =
        snapshot?.scope === scope
            ? snapshot
            : context?.recorded
              ? { scope, feature: context.feature, runs: context.recorded }
              : null;
    const readOnly = context?.recorded !== undefined;
    const feature = active?.feature ?? context?.feature;
    const enabled = !!context && !!feature?.enabled && !!feature?.available;
    const runs = enabled ? (active?.runs ?? []) : [];
    const hands = runs.find((run) => run.kind === 'hands');
    const object = runs.find((run) => run.kind === 'object');
    const pending = runs.some(
        (run) => run.status === 'running' || run.status === 'queued',
    );

    useEffect(() => {
        const element = video.current;
        if (!context || !element) return;
        const resize = () =>
            setViewport(
                videoViewport(
                    element.clientWidth,
                    element.clientHeight,
                    element.videoWidth,
                    element.videoHeight,
                ),
            );
        const update = () => setTime(element.currentTime * 1000);
        const observer = new ResizeObserver(resize);
        observer.observe(element);
        element.addEventListener('loadedmetadata', resize);
        element.addEventListener('timeupdate', update);
        element.addEventListener('seeking', update);
        let frame = 0;
        let previous = -1;
        const draw = (_now: number, metadata: VideoFrameCallbackMetadata) => {
            const current = Math.floor(metadata.mediaTime * 5);
            if (current !== previous) {
                previous = current;
                setTime(metadata.mediaTime * 1000);
            }
            frame = element.requestVideoFrameCallback(draw);
        };
        if (element.requestVideoFrameCallback)
            frame = element.requestVideoFrameCallback(draw);
        resize();
        return () => {
            observer.disconnect();
            element.removeEventListener('loadedmetadata', resize);
            element.removeEventListener('timeupdate', update);
            element.removeEventListener('seeking', update);
            if (frame) element.cancelVideoFrameCallback?.(frame);
        };
    }, [scope, video, context]);

    useEffect(() => {
        if (
            !context ||
            context.recorded ||
            !context.feature.enabled ||
            !context.feature.available
        )
            return;
        const controller = new AbortController();
        let timer = 0;
        let revision = '';
        const poll = async () => {
            try {
                const result = await trackingRequest(
                    `${context.base}/tracking?media_id=${context.mediaId}&source_version=${context.sourceVersion}${revision ? `&since=${revision}` : ''}`,
                    undefined,
                    controller.signal,
                );
                if (controller.signal.aborted) return;
                revision = result.revision;
                if (result.runs)
                    setSnapshot({
                        scope,
                        feature: result.feature,
                        runs: result.runs,
                    });
                if (result.feature.enabled && result.feature.available)
                    timer = window.setTimeout(
                        () => {
                            if (document.visibilityState === 'visible')
                                void poll();
                            else
                                timer = window.setTimeout(
                                    () => void poll(),
                                    10000,
                                );
                        },
                        result.pending ? 2500 : 10000,
                    );
            } catch {
                if (controller.signal.aborted) return;
                setSnapshot({
                    scope,
                    feature: { ...context.feature, enabled: false },
                    runs: [],
                });
                setError('تعذّر تحديث التتبّع. حدّث الصفحة.');
            }
        };
        void poll();
        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [scope, refresh, context]);

    const submit = async (kind: 'hands' | 'object') => {
        if (
            !context ||
            readOnly ||
            busy ||
            !enabled ||
            !feature?.ready ||
            pending
        )
            return;
        const identity = scope;
        setBusy(true);
        setError('');
        const command = {
            kind,
            media_id: context.mediaId,
            source_version: context.sourceVersion,
            ...(kind === 'object'
                ? {
                      box,
                      start_ms: Math.floor(
                          (video.current?.currentTime ?? 0) * 1000,
                      ),
                      label,
                  }
                : {}),
        };
        const fingerprint = `${identity}:${JSON.stringify(command)}`;
        if (retry.current?.fingerprint !== fingerprint)
            retry.current = { fingerprint, key: crypto.randomUUID() };
        try {
            await trackingRequest(`${context.base}/tracking`, {
                ...command,
                request_key: retry.current.key,
            });
            if (generation.current !== identity) return;
            retry.current = null;
            setSelecting(false);
            setBox(null);
            setHandsOn(true);
            setObjectOn(true);
            setRefresh((value) => value + 1);
        } catch {
            if (generation.current === identity)
                setError('تعذّر بدء التتبّع. تحقق من التفعيل وحدود الاستخدام.');
        } finally {
            if (generation.current === identity) setBusy(false);
        }
    };
    const chooseObject = () => {
        video.current?.pause();
        setSelecting((value) => !value);
        setBox(null);
        setError('');
    };
    return {
        enabled,
        readOnly,
        feature,
        runs,
        hands,
        object,
        pending,
        selecting,
        setSelecting,
        box,
        setBox,
        label,
        setLabel,
        handsOn,
        setHandsOn,
        objectOn,
        setObjectOn,
        busy,
        error,
        viewport,
        time,
        submit,
        chooseObject,
    };
}
export type VideoTrackingState = ReturnType<typeof useVideoTracking>;
