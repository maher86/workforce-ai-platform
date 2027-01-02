import { Head, Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import { Printer, AlertCircle, CheckCircle2 } from 'lucide-react';
import CompanyLayout from '@/components/company-layout';
import { Button } from '@/components/ui/button';
import { useUiLocale } from '@/hooks/use-ui-locale';

type Document = {
    employee: { id: number; name: string; phone: string | null };
    generated_at: string;
    timezone: string;
    period_complete: boolean;
    period: { from: string; to: string };
    metrics: {
        submitted_reports: number;
        completed_tasks: null;
        recorded_presence_seconds: number | null;
        closed_session_seconds: number;
        missing_checkouts: number;
        late_minutes: number | null;
        attendance_days: number;
    };
    analysis: {
        activities: {
            description: string;
            evidence_id: string;
            quote: string;
        }[];
        uncertainties: string[];
    };
    provenance: { model: string; provider: string };
    reports: {
        report_id: number;
        source_version: number;
        original: Record<string, string>;
        english_translation: string | null;
    }[];
    attendance: {
        id: number;
        day: string;
        in: string;
        out: string | null;
        recorded_seconds: number | null;
        late_minutes: number | null;
    }[];
};
export default function Summary({
    tenantId,
    summary,
    document: documentData,
    stale,
    canResumePublication,
}: {
    tenantId: number;
    summary: {
        id: number;
        membership_id: number;
        period: string;
        period_start: string;
        period_end: string;
        status: string;
        generation_attempts: number;
    };
    document: Document | null;
    stale: boolean;
    canResumePublication: boolean;
}) {
    const { t, locale } = useUiLocale();
    useEffect(() => {
        if (!['pending', 'generating', 'publishing'].includes(summary.status))
            return;
        const timer = setInterval(
            () =>
                router.reload({
                    only: [
                        'summary',
                        'document',
                        'stale',
                        'canResumePublication',
                    ],
                }),
            8000,
        );
        return () => clearInterval(timer);
    }, [summary.status]);
    const labels: Record<string, string> = {
        pending: 'بانتظار المعالجة',
        generating: 'جارٍ إنشاء الملخص',
        publishing: 'جارٍ الحفظ',
        failed: 'تعذّر إنشاء الملخص',
    };
    const time = (value: string) =>
        new Intl.DateTimeFormat(locale, {
            timeZone: 'Asia/Dubai',
            hour: '2-digit',
            minute: '2-digit',
        }).format(new Date(value));
    const d = documentData;
    return (
        <CompanyLayout tenantId={tenantId} title={t('ملخص الفترة')}>
            {d && (
                <Head
                    title={`${d.employee.phone ?? d.employee.name}-${d.period.from}-${d.period.to}`}
                />
            )}
            <div className="company-actions print:hidden">
                <Link
                    className="company-link"
                    href={`/tenants/${tenantId}/employees/${summary.membership_id}/summaries`}
                >
                    {t('الأرشيف المحفوظ')}
                </Link>
                {d && (
                    <Button onClick={() => window.print()}>
                        <Printer size={17} />
                        {t('تصدير أو مشاركة PDF')}
                    </Button>
                )}
            </div>
            {stale && (
                <div className="company-notice">
                    <AlertCircle size={18} />
                    <div>
                        <p>
                            {t(
                                'تغيّرت البيانات بعد إنشاء هذا الملخص. هذه نسخة محفوظة؛ أنشئ ملخصًا جديدًا من الأرشيف لتضمين التغييرات.',
                            )}
                        </p>
                        <Button
                            className="mt-3 print:hidden"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    `/tenants/${tenantId}/employees/${summary.membership_id}/summaries`,
                                    {
                                        period: summary.period,
                                        date: summary.period_start,
                                        refresh: true,
                                    },
                                )
                            }
                        >
                            {t('إنشاء نسخة محدّثة')}
                        </Button>
                    </div>
                </div>
            )}
            {!d ? (
                <section className="company-panel" role="status">
                    <h2>{t(labels[summary.status] ?? summary.status)}</h2>
                    {summary.status === 'failed' && (
                        <p>
                            {t(
                                'حُفظت حالة الطلب. لا نكرر توليد AI تلقائيًا بعد فشل غير مؤكد.',
                            )}
                        </p>
                    )}
                    {summary.status === 'failed' &&
                        !canResumePublication &&
                        summary.generation_attempts < 3 && (
                            <Button
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            t(
                                                'إعادة المحاولة قد تستهلك طلب AI جديدًا. هل تريد المتابعة؟',
                                            ),
                                        )
                                    )
                                        router.post(
                                            `/tenants/${tenantId}/summaries/${summary.id}/retry`,
                                            {
                                                confirmed: true,
                                                expected_attempts:
                                                    summary.generation_attempts,
                                            },
                                        );
                                }}
                            >
                                {t('إعادة محاولة توليد الملخص')}
                            </Button>
                        )}
                    {canResumePublication && (
                        <Button
                            onClick={() =>
                                router.post(
                                    `/tenants/${tenantId}/summaries/${summary.id}/resume`,
                                )
                            }
                        >
                            {t('إعادة محاولة حفظ JSON دون توليد جديد')}
                        </Button>
                    )}
                </section>
            ) : (
                <article className="company-report">
                    {!d.period_complete && (
                        <p className="company-notice">
                            {t(
                                'الفترة لم تنتهِ عند إنشاء هذه النسخة؛ الملخص يشمل البيانات المتاحة فقط.',
                            )}
                        </p>
                    )}
                    <header className="company-report-header">
                        <span className="company-eyebrow">
                            TEAM RECAP · {t('ملخص محفوظ')}
                        </span>
                        <h2>
                            <bdi>{d.employee.name}</bdi>
                        </h2>
                        <p>
                            <bdi>{d.employee.phone}</bdi>
                        </p>
                        <p dir="ltr">
                            {d.period.from} — {d.period.to} · Asia/Dubai
                        </p>
                        <p className="company-caption">
                            {t('تاريخ الإنشاء')}:{' '}
                            {new Intl.DateTimeFormat(locale, {
                                timeZone: 'Asia/Dubai',
                                dateStyle: 'medium',
                                timeStyle: 'short',
                            }).format(new Date(d.generated_at))}
                        </p>
                    </header>
                    <div className="company-metrics">
                        {[
                            [
                                t('التقارير المرسلة'),
                                d.metrics.submitted_reports,
                            ],
                            [t('أيام تسجيل الحضور'), d.metrics.attendance_days],
                            [
                                t('ساعات الحضور المسجلة'),
                                d.metrics.recorded_presence_seconds === null
                                    ? '—'
                                    : (
                                          d.metrics.recorded_presence_seconds /
                                          3600
                                      ).toFixed(2),
                            ],
                            [t('دقائق التأخير'), d.metrics.late_minutes ?? '—'],
                        ].map(([label, value]) => (
                            <div key={label}>
                                <span>{label}</span>
                                <strong>{value}</strong>
                            </div>
                        ))}
                    </div>
                    <p className="company-caption">
                        {t(
                            'الأعمال أدناه مبلّغ عنها من الموظف، وليست مهامًا مؤكدة الإنجاز. مدة الحضور بين الدخول والخروج لا تثبت ساعات العمل الفعلية.',
                        )}
                    </p>
                    {d.metrics.missing_checkouts > 0 && (
                        <p className="company-notice">
                            {t(
                                'توجد تسجيلات خروج ناقصة؛ إجمالي الحضور غير مكتمل.',
                            )}{' '}
                            {t('ساعات الفترات المغلقة')}:{' '}
                            {(d.metrics.closed_session_seconds / 3600).toFixed(
                                2,
                            )}
                        </p>
                    )}
                    <section className="company-report-section">
                        <h3>{t('ملخص الأعمال المبلّغ عنها')}</h3>
                        {d.analysis.activities.length === 0 ? (
                            <p>
                                {t(
                                    'لا توجد أنشطة مستخلصة. راجع التقارير الأصلية.',
                                )}
                            </p>
                        ) : (
                            d.analysis.activities.map((activity, i) => (
                                <div className="company-activity" key={i}>
                                    <CheckCircle2 size={18} />
                                    <div>
                                        <p lang="en" dir="ltr">
                                            {activity.description}
                                        </p>
                                        <blockquote dir="auto">
                                            {activity.quote}
                                        </blockquote>
                                        <code dir="ltr">
                                            {activity.evidence_id}
                                        </code>
                                    </div>
                                </div>
                            ))
                        )}
                    </section>
                    {d.analysis.uncertainties.length > 0 && (
                        <section className="company-report-section">
                            <h3>{t('حدود الملخص ونقاط غير مؤكدة')}</h3>
                            <ul>
                                {d.analysis.uncertainties.map((item, i) => (
                                    <li key={i} dir="auto">
                                        {item}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                    <section className="company-report-section">
                        <h3>{t('سجل الحضور')}</h3>
                        {d.attendance.length === 0 ? (
                            <p>{t('لا توجد بيانات حضور مسجلة')}</p>
                        ) : (
                            <div className="company-table-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            {[
                                                'التاريخ',
                                                'وقت الدخول',
                                                'وقت الخروج',
                                                'مدة الحضور',
                                                'التأخير',
                                            ].map((label) => (
                                                <th key={label}>{t(label)}</th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {d.attendance.map((row) => (
                                            <tr key={row.id}>
                                                <td>{row.day}</td>
                                                <td>{time(row.in)}</td>
                                                <td>
                                                    {row.out
                                                        ? time(row.out)
                                                        : '—'}
                                                </td>
                                                <td>
                                                    {row.recorded_seconds ===
                                                    null
                                                        ? '—'
                                                        : (
                                                              row.recorded_seconds /
                                                              3600
                                                          ).toFixed(2)}
                                                </td>
                                                <td>
                                                    {row.late_minutes ?? '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                    <section className="company-report-section">
                        <h3>{t('الأدلة الأصلية والترجمة الإنجليزية')}</h3>
                        {d.reports.map((report) => (
                            <details
                                key={report.report_id}
                                className="company-evidence"
                            >
                                <summary>
                                    {t('تقرير')} #{report.report_id} · v
                                    {report.source_version}
                                </summary>
                                <div>
                                    {Object.entries(report.original).map(
                                        ([id, text]) => (
                                            <blockquote key={id} dir="auto">
                                                {text}
                                            </blockquote>
                                        ),
                                    )}
                                    {report.english_translation && (
                                        <p lang="en" dir="ltr">
                                            {report.english_translation}
                                        </p>
                                    )}
                                    <Link
                                        className="company-link print:hidden"
                                        href={`/tenants/${tenantId}/reports/${report.report_id}`}
                                    >
                                        {t('فتح التقرير الحالي')}
                                    </Link>
                                </div>
                            </details>
                        ))}
                    </section>
                    <footer className="company-caption">
                        {t('ملخص مولّد آليًا قابل للمراجعة')}
                        {' · '}
                        {d.provenance.provider} · {d.provenance.model} · #
                        {summary.id}
                    </footer>
                </article>
            )}
            {d && (
                <p className="company-caption print:hidden">
                    {t(
                        'اختر حفظ كـPDF من نافذة الطباعة، ثم شارك الملف المحفوظ. يُصدّر العرض المرئي نفسه دون توليد AI جديد.',
                    )}
                </p>
            )}
        </CompanyLayout>
    );
}
