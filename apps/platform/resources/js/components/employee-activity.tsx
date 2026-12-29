import { Link } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowLeft,
    ArrowRight,
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    Clock3,
    FileAudio,
    FileText,
    Film,
    LoaderCircle,
    RefreshCw,
    Play,
    TriangleAlert,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useReportProgress } from '@/hooks/use-report-upload';
import { processingReport } from '@/lib/report-progress';
import type { DayPages } from '@/components/report-day-accordion';
import VoicePlayback from '@/components/voice-playback';
import { useUiLocale } from '@/hooks/use-ui-locale';
type ReportItem = {
    id: number;
    status: string;
    created_at: string;
    attachments: { id: number; kind: string }[];
};
function Day({
    day,
    total,
    endpoint,
    scope,
    refreshKey,
}: {
    day: string;
    total: number;
    endpoint: string;
    scope: string | null;
    refreshKey: string;
}) {
    const { t, locale } = useUiLocale();
    const [reports, setReports] = useState<ReportItem[]>([]);
    const [loaded, setLoaded] = useState(false);
    const [busy, setBusy] = useState(false);
    const [next, setNext] = useState<number | null>(null);
    const [error, setError] = useState('');
    const lock = useRef(false);
    const details = useRef<HTMLDetailsElement>(null);
    const request = useRef<AbortController | null>(null);
    const identity = useRef('');
    const load = useCallback(
        async (page = 1) => {
            if (lock.current || !scope) return;
            lock.current = true;
            const controller = new AbortController();
            request.current = controller;
            setBusy(true);
            setError('');
            try {
                const response = await fetch(
                    `${endpoint}${endpoint.includes('?') ? '&' : '?'}day=${encodeURIComponent(day)}&reports_page=${page}`,
                    {
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-Employee-Upload-Scope': scope,
                        },
                        signal: controller.signal,
                    },
                );
                if (
                    !response.ok ||
                    !response.headers
                        .get('Content-Type')
                        ?.includes('application/json')
                )
                    throw new Error();
                const result = (await response.json()) as {
                    data: ReportItem[];
                    current_page: number;
                    last_page: number;
                };
                if (controller.signal.aborted || request.current !== controller)
                    return;
                setReports((old) =>
                    page === 1 ? result.data : [...old, ...result.data],
                );
                setNext(
                    result.current_page < result.last_page
                        ? result.current_page + 1
                        : null,
                );
                setLoaded(true);
            } catch {
                if (controller.signal.aborted || request.current !== controller)
                    return;
                setError('تعذّر تحميل التقارير. تحقق من الاتصال وأعد المحاولة.');
            } finally {
                if (
                    !controller.signal.aborted &&
                    request.current === controller
                ) {
                    lock.current = false;
                    setBusy(false);
                }
            }
        },
        [day, endpoint, scope],
    );
    useEffect(() => {
        request.current?.abort();
        lock.current = false;
        setBusy(false);
        setLoaded(false);
        setNext(null);
        setError('');
        const currentIdentity = `${scope}:${endpoint}:${day}`;
        if (identity.current !== currentIdentity) setReports([]);
        identity.current = currentIdentity;
        if (details.current?.open) void load();
        return () => request.current?.abort();
    }, [day, endpoint, scope, total, refreshKey, load]);
    return (
        <details
            ref={details}
            className="employee-day group"
            onToggle={(event) => {
                if (event.currentTarget.open && !loaded) void load();
            }}
        >
            <summary className="employee-day-heading">
                <span className="flex items-center gap-3">
                    <CalendarDays size={20} />
                    <time dateTime={day} className="tabular-nums">
                        {new Intl.DateTimeFormat(
                            locale === 'ar' ? 'ar-AE' : 'en-GB',
                            {
                                day: 'numeric',
                                month: 'short',
                                year: 'numeric',
                                timeZone: 'Asia/Dubai',
                            },
                        ).format(new Date(`${day}T12:00:00Z`))}
                    </time>
                </span>
                <span className="flex items-center gap-3">
                    <span className="employee-day-total text-xs">{total}</span>
                    <ChevronDown
                        size={19}
                        className="transition-transform group-open:rotate-180"
                    />
                </span>
            </summary>
            <div className="divide-y divide-slate-200/70 px-2 pb-2">
                {reports.map((report) => (
                    <article
                        key={report.id}
                        className="flex flex-wrap items-center gap-2 py-3 sm:flex-nowrap"
                    >
                        <Link
                            href={`/employee/reports/${report.id}`}
                            aria-label={t('فتح التقرير {id}', {
                                id: report.id,
                            })}
                            className="flex shrink-0 items-center gap-1.5 rounded-xl p-1 text-slate-500"
                        >
                            <Clock3 size={13} />
                            <time className="text-xs tabular-nums">
                                {new Date(report.created_at).toLocaleTimeString(
                                    'en-GB',
                                    {
                                        timeZone: 'Asia/Dubai',
                                        hour: '2-digit',
                                        minute: '2-digit',
                                        hour12: false,
                                    },
                                )}
                            </time>
                        </Link>
                        {report.attachments
                            .filter((item) => item.kind === 'audio')
                            .map((item) => (
                                <VoicePlayback
                                    key={item.id}
                                    src={`/employee/reports/${report.id}/media/${item.id}`}
                                />
                            ))}
                        <Link
                            href={`/employee/reports/${report.id}`}
                            aria-label={
                                report.attachments.some(
                                    (item) => item.kind === 'video',
                                )
                                    ? `${t('فيديو التقرير')} ${report.id}`
                                    : t('صور وتفاصيل التقرير {id}', {
                                          id: report.id,
                                      })
                            }
                            className="flex shrink-0 items-center gap-1"
                        >
                            {report.attachments
                                .filter((item) => item.kind === 'video')
                                .map((item) => (
                                    <span
                                        key={item.id}
                                        title={t('تشغيل الفيديو')}
                                        className="relative grid h-11 w-12 place-items-center rounded-xl bg-orange-50 text-orange-600"
                                    >
                                        <Film size={25} aria-hidden="true" />
                                        <Play
                                            size={11}
                                            fill="currentColor"
                                            aria-hidden="true"
                                            className="absolute end-1 bottom-1 rounded-full bg-orange-50"
                                        />
                                    </span>
                                ))}
                            {report.attachments
                                .filter((item) => item.kind === 'image')
                                .slice(0, 2)
                                .map((item) => (
                                    <img
                                        key={item.id}
                                        src={`/employee/reports/${report.id}/media/${item.id}`}
                                        alt={t('صورة مرفقة بالتقرير')}
                                        loading="lazy"
                                        className="h-11 w-12 rounded-lg object-cover"
                                    />
                                ))}
                            {report.attachments.length === 0 && (
                                <FileText size={25} />
                            )}
                        </Link>
                        <span
                            role="img"
                            aria-label={report.status}
                            className="ms-auto px-1"
                        >
                            {report.status === 'ready' ? (
                                <CheckCircle2
                                    size={16}
                                    className="text-emerald-600"
                                />
                            ) : report.status === 'failed' ? (
                                <TriangleAlert
                                    size={16}
                                    className="text-red-600"
                                />
                            ) : (
                                <LoaderCircle
                                    size={16}
                                    className="animate-spin text-orange-500"
                                />
                            )}
                        </span>
                    </article>
                ))}
                <div className="flex items-center justify-center gap-4 py-2">
                    <button
                        type="button"
                        className="workforce-icon h-9 w-9"
                        aria-label={t('تحديث تقارير اليوم')}
                        disabled={busy}
                        onClick={() => void load()}
                    >
                        <RefreshCw
                            size={16}
                            className={busy ? 'animate-spin' : ''}
                        />
                    </button>
                    {next !== null && (
                        <button
                            type="button"
                            className="workforce-icon h-9 w-9"
                            aria-label={t('تحميل بقية تقارير اليوم')}
                            disabled={busy}
                            onClick={() => void load(next)}
                        >
                            <ArrowDown size={17} />
                        </button>
                    )}
                </div>
                {error && (
                    <p
                        role="alert"
                        className="rounded-xl bg-red-50 p-3 text-sm text-red-800"
                    >
                        {error}
                    </p>
                )}
            </div>
        </details>
    );
}
export default function EmployeeActivity({
    days,
    endpoint = '/employee/report-days',
}: {
    days: DayPages;
    endpoint?: string;
}) {
    const { t, direction } = useUiLocale();
    const progress = useReportProgress();
    const refreshKey = progress.reports
        .filter((report) => !processingReport(report))
        .map(
            (report) =>
                `${report.id}:${report.source_version}:${report.status}`,
        )
        .sort()
        .join(',');
    return (
        <div className="space-y-3">
            {days.data.length === 0 && (
                <div
                    className="employee-empty"
                    aria-label={t('لا توجد تقارير بعد')}
                >
                    <FileAudio size={30} strokeWidth={1.5} />
                </div>
            )}
            {days.data.map((day) => (
                <Day
                    key={endpoint + day.day}
                    {...day}
                    endpoint={endpoint}
                    scope={progress.scope}
                    refreshKey={refreshKey}
                />
            ))}
            {days.links.filter((link) => link.url).length > 1 && (
                <nav
                    aria-label={t('صفحات أيام التقارير')}
                    className="flex justify-center gap-3"
                >
                    {days.links.map(
                        (link, index) =>
                            link.url && (
                                <Link
                                    key={index}
                                    href={link.url}
                                    aria-current={
                                        link.active ? 'page' : undefined
                                    }
                                    aria-label={
                                        index === 0
                                            ? t('أيام أحدث')
                                            : index === days.links.length - 1
                                              ? t('أيام أقدم')
                                              : t('صفحة {page}', {
                                                    page: link.label,
                                                })
                                    }
                                    className={`workforce-icon ${link.active ? 'border-orange-400 text-orange-600' : ''}`}
                                >
                                    {index === 0 ? (
                                        direction === 'rtl' ? (
                                            <ArrowRight size={18} />
                                        ) : (
                                            <ArrowLeft size={18} />
                                        )
                                    ) : index === days.links.length - 1 ? (
                                        direction === 'rtl' ? (
                                            <ArrowLeft size={18} />
                                        ) : (
                                            <ArrowRight size={18} />
                                        )
                                    ) : (
                                        link.label
                                    )}
                                </Link>
                            ),
                    )}
                </nav>
            )}
        </div>
    );
}
