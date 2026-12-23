import { useEffect, useRef, useState } from 'react';
import { Play, Film, Maximize } from 'lucide-react';
import type { VideoAsset } from '@/lib/video';
import { videoTime } from '@/lib/video';
import { useUiLocale } from '@/hooks/use-ui-locale';
import { useVideoTracking } from '@/hooks/use-video-tracking';
import VideoTrackingControls from './video-tracking-controls';
import type { TrackingContext } from '@/lib/video-tracking';

export default function VideoEvidencePlayer({
    base,
    mediaId,
    assets = [],
    seek,
    localSrc,
    compact = false,
    loop = false,
    tracking,
}: {
    base?: string;
    mediaId?: number;
    assets?: VideoAsset[];
    seek?: { seconds: number; key: number };
    localSrc?: string;
    compact?: boolean;
    loop?: boolean;
    tracking?: TrackingContext;
}) {
    const { t } = useUiLocale();
    const video = useRef<HTMLVideoElement>(null);
    const stage = useRef<HTMLDivElement>(null);
    const trackingState = useVideoTracking(tracking, video);
    const [playing, setPlaying] = useState(false);
    const [selected, setSelected] = useState<number | null>(null);
    const frames = assets.filter(
        (asset) =>
            asset.media_id === mediaId && asset.kind.startsWith('frame-'),
    );
    const playback = assets.find(
        (asset) => asset.media_id === mediaId && asset.kind === 'playback',
    );
    const url = (id: number) => `${base}/media/${mediaId}/assets/${id}`;
    const lastSeek = useRef<number | undefined>(undefined);
    // A source-linked seek is applied after the player has metadata, without downloading all list videos.
    const applySeek = () => {
        if (seek && video.current && lastSeek.current !== seek.key) {
            video.current.currentTime = seek.seconds;
            lastSeek.current = seek.key;
        }
    };
    useEffect(() => {
        if (
            seek &&
            video.current?.readyState &&
            lastSeek.current !== seek.key
        ) {
            video.current.currentTime = seek.seconds;
            lastSeek.current = seek.key;
        }
    }, [seek]);
    const src = localSrc ?? (playback ? url(playback.id) : undefined);
    return (
        <section
            aria-label={t('فيديو التقرير')}
            className="min-w-0 overflow-hidden rounded-[1.75rem] border border-white bg-white p-2 shadow-sm sm:p-3"
        >
            <div
                ref={stage}
                className={`video-tracking-stage relative overflow-hidden rounded-[1.25rem] bg-slate-950 ${compact ? '' : 'aspect-video'}`}
            >
                {src ? (
                    <video
                        ref={video}
                        src={src}
                        poster={frames[0] ? url(frames[0].id) : undefined}
                        controls
                        loop={loop}
                        playsInline
                        preload="metadata"
                        aria-label={t('تشغيل فيديو التقرير')}
                        className={`w-full ${compact ? 'max-h-96' : 'h-full'} object-contain`}
                        onLoadedMetadata={applySeek}
                        onPlay={() => setPlaying(true)}
                        onPause={() => setPlaying(false)}
                        onEnded={() => setPlaying(false)}
                    />
                ) : (
                    <div className="grid aspect-video place-items-center gap-2 p-8 text-slate-300">
                        <Film size={48} />
                        <p className="text-center text-sm">
                            {t('جارٍ تجهيز الفيديو للعرض')}
                        </p>
                    </div>
                )}
                {src && !playing && !trackingState.selecting && (
                    <button
                        type="button"
                        aria-label={t('تشغيل الفيديو')}
                        onClick={() => {
                            void video.current?.play().catch(() => undefined);
                        }}
                        className="absolute top-1/2 left-1/2 grid size-16 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full border border-white/70 bg-white/95 text-slate-900 shadow-lg transition hover:scale-105"
                    >
                        <Play size={29} className="ms-1" fill="currentColor" />
                    </button>
                )}
                {src && (
                    <button
                        type="button"
                        aria-label={t('ملء الشاشة')}
                        onClick={() => {
                            void stage.current?.requestFullscreen?.();
                        }}
                        className="absolute end-3 top-3 z-20 grid size-11 place-items-center rounded-full bg-slate-950/50 text-white"
                    >
                        <Maximize size={18} />
                    </button>
                )}
                {src && tracking && (
                    <VideoTrackingControls state={trackingState} overlay />
                )}
            </div>
            {frames.length > 0 && (
                <div
                    className="mt-3 grid grid-cols-6 gap-1.5"
                    aria-label={t('لقطات الفيديو')}
                >
                    {frames.map((frame) => (
                        <button
                            type="button"
                            key={frame.id}
                            aria-label={`${t('انتقل إلى اللقطة')} ${videoTime(frame.offset_seconds)}`}
                            aria-pressed={selected === frame.id}
                            onClick={() => {
                                if (video.current)
                                    video.current.currentTime =
                                        frame.offset_seconds;
                                setSelected(frame.id);
                            }}
                            className={`relative min-h-11 overflow-hidden rounded-xl border-2 ${selected === frame.id ? 'border-orange-500' : 'border-transparent'}`}
                        >
                            <img
                                src={url(frame.id)}
                                alt=""
                                loading="lazy"
                                className="aspect-video w-full object-cover"
                            />
                            <span
                                className="absolute inset-x-0 bottom-0 bg-slate-950/60 text-[9px] text-white"
                                dir="ltr"
                            >
                                {videoTime(frame.offset_seconds)}
                            </span>
                        </button>
                    ))}
                </div>
            )}
            {src && tracking && <VideoTrackingControls state={trackingState} />}
        </section>
    );
}
