import { useRef } from 'react';
import {
    Hand,
    Crosshair,
    RotateCcw,
    Check,
    X,
    Radar,
    Eye,
    Info,
} from 'lucide-react';
import { useUiLocale } from '@/hooks/use-ui-locale';
import type { VideoTrackingState } from '@/hooks/use-video-tracking';
import { handEdges, sampleAt, selectionBox } from '@/lib/video-tracking';
import type { Point } from '@/lib/video-tracking';

export default function VideoTrackingControls({
    state,
    overlay = false,
}: {
    state: VideoTrackingState;
    overlay?: boolean;
}) {
    const { t } = useUiLocale();
    const start = useRef<Point | null>(null);
    if (!state.enabled)
        return !overlay && state.error ? (
            <p role="alert" className="mt-3 text-sm text-red-700">
                {t(state.error)}
            </p>
        ) : null;
    const hand = state.handsOn
        ? sampleAt(state.hands?.result, state.time)
        : null;
    const object = state.objectOn
        ? sampleAt(state.object?.result, state.time)
        : null;
    const { width, height, left, top } = state.viewport;
    const selected = state.selecting ? state.box : null;
    const box = selected
        ? [selected.x, selected.y, selected.w, selected.h]
        : object?.box;
    if (overlay)
        return width > 0 && height > 0 ? (
            <svg
                aria-label={t('طبقة تتبّع الفيديو')}
                viewBox={`0 0 ${width} ${height}`}
                preserveAspectRatio="none"
                className={`absolute z-10 touch-none ${state.selecting ? 'cursor-crosshair' : 'pointer-events-none'}`}
                style={{ width, height, left, top }}
                onPointerDown={(event) => {
                    if (!state.selecting) return;
                    event.currentTarget.setPointerCapture(event.pointerId);
                    const r = event.currentTarget.getBoundingClientRect();
                    start.current = [
                        (event.clientX - r.left) / r.width,
                        (event.clientY - r.top) / r.height,
                    ];
                    state.setBox(null);
                }}
                onPointerMove={(event) => {
                    if (!state.selecting || !start.current) return;
                    const r = event.currentTarget.getBoundingClientRect();
                    state.setBox(
                        selectionBox(start.current, [
                            (event.clientX - r.left) / r.width,
                            (event.clientY - r.top) / r.height,
                        ]),
                    );
                }}
                onPointerUp={() => {
                    start.current = null;
                }}
                onPointerCancel={() => {
                    start.current = null;
                    state.setBox(null);
                }}
            >
                {hand?.hands.map((points, index) => (
                    <g
                        key={index}
                        stroke={index === 0 ? '#fb923c' : '#2dd4bf'}
                        fill={index === 0 ? '#fff7ed' : '#ccfbf1'}
                    >
                        {handEdges.map(([a, b]) => (
                            <line
                                key={`${a}-${b}`}
                                x1={points[a][0] * width}
                                y1={points[a][1] * height}
                                x2={points[b][0] * width}
                                y2={points[b][1] * height}
                                strokeWidth="2"
                            />
                        ))}
                        {points.map(([x, y], i) => (
                            <circle
                                key={i}
                                cx={x * width}
                                cy={y * height}
                                r="3"
                                strokeWidth="1.5"
                            />
                        ))}
                    </g>
                ))}
                {box && (
                    <rect
                        x={box[0] * width}
                        y={box[1] * height}
                        width={box[2] * width}
                        height={box[3] * height}
                        rx="8"
                        fill={state.selecting ? '#fb923c20' : 'none'}
                        stroke="#fb923c"
                        strokeWidth="2.5"
                        strokeDasharray={state.selecting ? '7 5' : undefined}
                    />
                )}
            </svg>
        ) : null;
    const summary = state.hands?.result;
    return (
        <div className="mt-3 space-y-3 rounded-2xl border border-orange-100 bg-gradient-to-br from-orange-50/80 to-white p-3 sm:p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        aria-pressed={!!summary && state.handsOn}
                        title={t('تتبّع اليدين معًا')}
                        disabled={
                            state.busy ||
                            state.pending ||
                            !state.feature?.ready ||
                            (state.readOnly && !summary)
                        }
                        className={`inline-flex min-h-11 items-center gap-2 rounded-xl border px-3 text-sm font-semibold transition disabled:opacity-40 ${summary && state.handsOn ? 'border-orange-400 bg-orange-500 text-white shadow-sm' : 'border-orange-100 bg-white text-slate-700 hover:bg-orange-50'}`}
                        onClick={() => {
                            if (summary) state.setHandsOn(!state.handsOn);
                            else void state.submit('hands');
                        }}
                    >
                        <Hand size={19} />
                        {t('اليدان')}
                    </button>
                    <button
                        type="button"
                        aria-pressed={state.selecting}
                        title={t('حدد قطعة داخل الفيديو لتتبّعها')}
                        disabled={
                            state.readOnly ||
                            state.busy ||
                            state.pending ||
                            !state.feature?.ready
                        }
                        className={`inline-flex min-h-11 items-center gap-2 rounded-xl border px-3 text-sm font-semibold transition disabled:opacity-40 ${state.selecting ? 'border-orange-400 bg-orange-100 text-orange-900' : 'border-orange-100 bg-white text-slate-700 hover:bg-orange-50'}`}
                        onClick={state.chooseObject}
                    >
                        <Crosshair size={19} />
                        {t('تحديد قطعة')}
                    </button>
                    {summary && !state.readOnly && (
                        <button
                            type="button"
                            disabled={state.busy || state.pending}
                            onClick={() => void state.submit('hands')}
                            className="grid size-11 place-items-center rounded-xl border bg-white text-slate-500 disabled:opacity-40"
                            aria-label={t('إعادة تحليل اليدين')}
                        >
                            <RotateCcw size={17} />
                        </button>
                    )}
                    {state.object?.result && (
                        <button
                            type="button"
                            aria-pressed={state.objectOn}
                            onClick={() => state.setObjectOn(!state.objectOn)}
                            className="inline-flex min-h-11 items-center gap-2 rounded-xl border bg-white px-3 text-sm"
                        >
                            <Eye size={17} />
                            <span dir="auto">
                                {state.object.options.label ||
                                    t('القطعة المحددة')}
                            </span>
                        </button>
                    )}
                </div>
                {(state.pending || state.busy) && (
                    <span
                        role="status"
                        className="flex items-center gap-2 rounded-full bg-orange-100 px-3 py-2 text-xs text-orange-800"
                    >
                        <Radar
                            size={16}
                            className="motion-safe:animate-pulse"
                        />
                        {t(
                            state.runs.some((run) => run.status === 'running')
                                ? 'جارٍ تتبّع الفيديو'
                                : 'التحليل في الانتظار',
                        )}
                    </span>
                )}
                {summary && (
                    <span
                        className={`inline-flex items-center gap-2 rounded-full px-3 py-2 text-sm font-semibold ${summary.accepted ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-800'}`}
                    >
                        {summary.accepted ? (
                            <Check size={17} />
                        ) : (
                            <X size={17} />
                        )}
                        <span>
                            {t(
                                summary.accepted
                                    ? 'مقبول للرصد'
                                    : 'أقل من حد الرصد',
                            )}{' '}
                            · {summary.coverage_percent}%
                        </span>
                    </span>
                )}
            </div>
            {state.selecting && (
                <div className="space-y-3 rounded-xl border border-orange-200 bg-white p-3">
                    <p className="text-sm text-slate-600">
                        {t(
                            'ارسم مربعًا حول القطعة في الصورة الموقوفة، ثم ابدأ التتبّع.',
                        )}
                    </p>
                    <input
                        aria-label={t('اسم القطعة اختياري')}
                        placeholder={t('اسم القطعة اختياري')}
                        maxLength={80}
                        value={state.label}
                        onChange={(event) => state.setLabel(event.target.value)}
                        className="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                        dir="auto"
                    />
                    <div className="flex gap-2">
                        <button
                            type="button"
                            disabled={
                                !state.box ||
                                state.box.w < 0.02 ||
                                state.box.h < 0.02 ||
                                state.busy
                            }
                            onClick={() => void state.submit('object')}
                            className="rounded-xl bg-orange-500 px-4 py-2 text-sm font-semibold text-white disabled:opacity-40"
                        >
                            {t('بدء التتبّع')}
                        </button>
                        <button
                            type="button"
                            onClick={() => state.setSelecting(false)}
                            className="rounded-xl border px-4 py-2 text-sm"
                        >
                            {t('إلغاء')}
                        </button>
                    </div>
                </div>
            )}
            {summary && (
                <div>
                    <div
                        role="img"
                        aria-label={`${t('نسبة رصد اليدين معًا')} ${summary.coverage_percent}%`}
                        className="flex h-2 overflow-hidden rounded-full bg-slate-100"
                    >
                        {summary.samples.map((sample) => (
                            <span
                                key={sample.t}
                                style={{
                                    flex: Math.min(
                                        summary.step_ms,
                                        summary.duration_ms - sample.t,
                                    ),
                                }}
                                className={
                                    sample.both
                                        ? 'bg-emerald-400'
                                        : 'bg-red-300'
                                }
                            />
                        ))}
                    </div>
                    <p className="mt-2 text-xs text-slate-500">
                        {t(
                            'الأخضر: رُصدت اليدان معًا. الأحمر: لم تُرصدا معًا أو كانت الرؤية غير واضحة.',
                        )}
                    </p>
                </div>
            )}
            {!state.feature?.ready && (
                <p role="status" className="text-sm text-amber-800">
                    {t('عامل التتبّع غير متصل حاليًا.')}
                </p>
            )}
            {(state.hands?.status === 'failed' ||
                state.object?.status === 'failed') && (
                <p role="alert" className="text-sm text-red-700">
                    {t('تعذّر القياس. أعد المحاولة؛ لا توجد نتيجة قبول أو رفض.')}{' '}
                    [TRACKING-UNAVAILABLE]
                </p>
            )}
            {state.error && (
                <p role="alert" className="text-sm text-red-700">
                    {t(state.error)}
                </p>
            )}
            <p className="flex items-start gap-2 text-xs leading-relaxed text-slate-500">
                <Info size={15} className="mt-0.5 shrink-0" />
                {t(
                    'الحد 80% من مدة الفيديو لرصد اليدين معًا، بعينات كل 0.2 ثانية. الحجب والإضاءة والقفازات قد تؤثر. هذه جودة رصد فقط، والتقرير يبقى مسجلًا.',
                )}
            </p>
        </div>
    );
}
