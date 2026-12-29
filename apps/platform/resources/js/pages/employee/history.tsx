import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, CalendarDays, Search } from 'lucide-react';
import EmployeeActivity from '@/components/employee-activity';
import type { DayPages } from '@/components/report-day-accordion';
import { useUiLocale } from '@/hooks/use-ui-locale';
export default function History({
    period,
    days,
}: {
    period: { from: string; to: string };
    days: DayPages;
}) {
    const { t, locale, direction } = useUiLocale();
    const form = useForm({ from: period.from, to: period.to });
    const quick = (count: number) => {
        const today = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Dubai',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(new Date());
        const first = new Date(today + 'T12:00:00Z');
        first.setUTCDate(first.getUTCDate() - count + 1);
        router.get('/employee/history', {
            from: first.toISOString().slice(0, 10),
            to: today,
        });
    };
    return (
        <main
            dir={direction}
            lang={locale}
            className="workforce-surface employee-surface employee-app space-y-6"
        >
            <Head title={t('سجل تقاريري')} />
            <header className="employee-history-header">
                <Link
                    href="/employee"
                    aria-label={t('العودة لحسابي')}
                    className="employee-tool"
                >
                    <ArrowRight className="employee-back" />
                </Link>
                <CalendarDays className="text-slate-500" size={22} />
            </header>
            <form
                className="employee-period"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.get('/employee/history');
                }}
            >
                <div className="grid grid-cols-2 gap-3">
                    <input
                        aria-label={t('بداية الفترة بتوقيت دبي')}
                        type="date"
                        className="w-full min-w-0 rounded-xl border bg-white p-3 text-sm"
                        value={form.data.from}
                        onChange={(event) =>
                            form.setData('from', event.target.value)
                        }
                    />
                    <input
                        aria-label={t('نهاية الفترة بتوقيت دبي')}
                        type="date"
                        className="w-full min-w-0 rounded-xl border bg-white p-3 text-sm"
                        value={form.data.to}
                        onChange={(event) =>
                            form.setData('to', event.target.value)
                        }
                    />
                </div>
                <div className="flex items-center justify-between gap-3">
                    <div className="flex gap-3">
                        {[7, 30, 90].map((count) => (
                            <button
                                key={count}
                                type="button"
                                aria-label={t('آخر {count} يومًا', { count })}
                                className="workforce-icon font-bold tabular-nums"
                                onClick={() => quick(count)}
                            >
                                {count}
                            </button>
                        ))}
                    </div>
                    <button
                        aria-label={t('عرض تقاريري في الفترة المختارة')}
                        className="workforce-icon text-orange-600"
                        disabled={form.processing}
                    >
                        <Search />
                    </button>
                </div>
                {Object.values(form.errors).length > 0 && (
                    <p role="alert" className="text-sm text-red-700">
                        {Object.values(form.errors).join(' ')}
                    </p>
                )}
            </form>
            <EmployeeActivity
                key={period.from + period.to}
                days={days}
                endpoint={`/employee/report-days?${new URLSearchParams(period)}`}
            />
        </main>
    );
}
