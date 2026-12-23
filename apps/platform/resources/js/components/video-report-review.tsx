import { useState } from 'react';
import { Boxes, Clock3, Info, CircleHelp, Wrench, Eye } from 'lucide-react';
import VideoEvidencePlayer from './video-evidence-player';
import type { VideoAsset, VideoItem } from '@/lib/video';
import { videoTime } from '@/lib/video';
import { useUiLocale } from '@/hooks/use-ui-locale';
import type { TrackingContext } from '@/lib/video-tracking';

export default function VideoReportReview({
    base,
    mediaId,
    assets,
    payload,
    pending,
    tracking,
}: {
    base: string;
    mediaId: number;
    assets: VideoAsset[];
    payload?: { items?: VideoItem[]; uncertainties?: string[] };
    pending: boolean;
    tracking?: TrackingContext;
}) {
    const { t } = useUiLocale();
    const [seek, setSeek] = useState<{ seconds: number; key: number }>();
    const frames = assets.filter(
        (asset) =>
            asset.media_id === mediaId && asset.kind.startsWith('frame-'),
    );
    const labels = {
        visible: 'ظاهر في اللقطات',
        mentioned: 'مذكور فقط',
        planned: 'عمل مخطط',
        reported_use: 'استخدام حسب الموظف',
        reported_removal: 'إزالة حسب الموظف',
        unclear: 'غير واضح',
    };
    return (
        <section
            className="grid min-w-0 items-start gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(18rem,1fr)]"
            aria-label={t('مراجعة الفيديو')}
        >
            <VideoEvidencePlayer
                base={base}
                mediaId={mediaId}
                assets={assets}
                seek={seek}
                tracking={tracking}
            />
            <aside className="min-w-0 space-y-4 rounded-[1.75rem] border border-white bg-white/95 p-4 shadow-sm sm:p-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="flex items-center gap-2 text-lg font-bold">
                        <Boxes className="text-orange-500" size={21} />
                        {t('القطع المقترحة')}
                    </h2>
                    <span className="rounded-full bg-amber-50 px-3 py-1 text-xs text-amber-800">
                        {t('تحتاج مراجعة')}
                    </span>
                </div>
                {payload?.items?.map((item, index) => {
                    const frame = frames.find((asset) =>
                        item.evidence_ids.includes(`frame:${asset.id}`),
                    );
                    return (
                        <article
                            key={index}
                            className="space-y-3 rounded-2xl border border-slate-200 bg-slate-50/60 p-3"
                        >
                            <div className="flex items-start gap-3">
                                {frame ? (
                                    <button
                                        type="button"
                                        className="shrink-0 overflow-hidden rounded-xl ring-orange-400 focus-visible:ring-2"
                                        aria-label={t('افتح لقطة الدليل')}
                                        onClick={() =>
                                            setSeek({
                                                seconds: frame.offset_seconds,
                                                key: Date.now(),
                                            })
                                        }
                                    >
                                        <img
                                            className="h-16 w-20 object-cover"
                                            loading="lazy"
                                            alt={t('لقطة الدليل')}
                                            src={`${base}/media/${mediaId}/assets/${frame.id}`}
                                        />
                                    </button>
                                ) : (
                                    <span className="grid size-14 shrink-0 place-items-center rounded-xl bg-orange-50 text-orange-600">
                                        <Wrench />
                                    </span>
                                )}
                                <div className="min-w-0">
                                    <h3
                                        className="font-semibold break-words"
                                        dir="auto"
                                    >
                                        {item.name}
                                    </h3>
                                    <p className="mt-1 text-sm text-slate-500">
                                        {t('الكمية')}:{' '}
                                        <span dir="auto">
                                            {item.quantity ?? t('غير محددة')}
                                        </span>
                                    </p>
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2 text-xs">
                                <span className="inline-flex items-center gap-1 rounded-full bg-white px-2 py-1 text-slate-600">
                                    <Eye size={13} />
                                    {t(labels[item.status])}
                                </span>
                                {item.kind === 'tool' && (
                                    <span className="rounded-full bg-slate-200 px-2 py-1">
                                        {t('أداة عمل')}
                                    </span>
                                )}
                                {frame && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setSeek({
                                                seconds: frame.offset_seconds,
                                                key: Date.now(),
                                            })
                                        }
                                        className="inline-flex min-h-11 items-center gap-1 rounded-full px-2 text-orange-700"
                                    >
                                        <Clock3 size={13} />
                                        <span dir="ltr">
                                            {videoTime(frame.offset_seconds)}
                                        </span>
                                    </button>
                                )}
                            </div>
                            {item.quantity_quote && (
                                <blockquote
                                    dir="auto"
                                    className="border-s-2 border-orange-300 ps-3 text-sm text-slate-600"
                                >
                                    {item.quantity_quote}
                                </blockquote>
                            )}
                            {item.action_quote &&
                                item.action_quote !== item.quantity_quote && (
                                    <blockquote
                                        dir="auto"
                                        className="border-s-2 border-slate-200 ps-3 text-sm text-slate-600"
                                    >
                                        {item.action_quote}
                                    </blockquote>
                                )}
                            {item.notes && (
                                <p
                                    dir="auto"
                                    className="text-sm text-slate-500"
                                >
                                    {item.notes}
                                </p>
                            )}
                        </article>
                    );
                })}
                {!payload?.items?.length && (
                    <div className="rounded-2xl bg-slate-50 p-5 text-center text-sm text-slate-500">
                        <CircleHelp className="mx-auto mb-3 text-orange-400" />
                        {t(
                            pending
                                ? 'جارٍ تحليل اللقطات والكلام'
                                : 'لا توجد قطع واضحة للاقتراح',
                        )}
                    </div>
                )}
                {payload?.uncertainties?.map((note, index) => (
                    <p
                        key={index}
                        dir="auto"
                        className="rounded-xl bg-amber-50 p-3 text-sm text-amber-900"
                    >
                        {note}
                    </p>
                ))}
                <p className="flex items-start gap-2 rounded-xl bg-slate-100 p-3 text-xs leading-relaxed text-slate-600">
                    <Info size={17} className="mt-0.5 shrink-0" />
                    {t(
                        'اقتراحات من لقطات محدودة وكلام الموظف؛ لا تثبت التركيب أو إكمال العمل ولا تغيّر المخزون.',
                    )}
                </p>
            </aside>
        </section>
    );
}
