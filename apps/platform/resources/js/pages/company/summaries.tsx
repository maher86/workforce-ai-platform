import { Link, useForm } from '@inertiajs/react';
import { FileChartColumn, Sparkles } from 'lucide-react';
import CompanyLayout from '@/components/company-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useUiLocale } from '@/hooks/use-ui-locale';

export default function Summaries({
    tenantId,
    employee,
    summaries,
}: {
    tenantId: number;
    employee: { id: number; name: string; phone: string | null };
    summaries: {
        data: {
            id: number;
            period: string;
            period_start: string;
            period_end: string;
            status: string;
            created_at: string;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}) {
    const { t } = useUiLocale();
    const date = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Dubai',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());
    const form = useForm({ period: 'day', date });
    const labels: Record<string, string> = {
        day: 'يومي',
        week: 'أسبوعي',
        month: 'شهري',
        ready: 'جاهز',
        pending: 'بانتظار المعالجة',
        generating: 'جارٍ إنشاء الملخص',
        publishing: 'جارٍ الحفظ',
        failed: 'تعذّر إنشاء الملخص',
    };
    return (
        <CompanyLayout tenantId={tenantId} title={t('ملخصات الموظف')}>
            <div className="company-person-heading">
                <div>
                    <h2 className="text-xl font-semibold">
                        <bdi>{employee.name}</bdi>
                    </h2>
                    <p dir="ltr">{employee.phone}</p>
                </div>
                <Link
                    className="company-link"
                    href={`/tenants/${tenantId}/attendance`}
                >
                    {t('الحضور والدوام')}
                </Link>
            </div>
            <section className="company-panel">
                <h2 className="company-section-title">
                    <Sparkles size={19} />
                    {t('إنشاء ملخص AI')}
                </h2>
                <p className="company-caption">
                    {t(
                        'يُنشأ الملخص مرة واحدة لكل نسخة من البيانات، ويُحفظ JSON خاصًا. فتحه لاحقًا لا يعيد تشغيل AI. الأسبوع من الاثنين إلى الأحد.',
                    )}
                </p>
                <form
                    className="company-actions"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(
                            `/tenants/${tenantId}/employees/${employee.id}/summaries`,
                        );
                    }}
                >
                    <label>
                        {t('الفترة')}
                        <select
                            value={form.data.period}
                            onChange={(e) =>
                                form.setData('period', e.target.value)
                            }
                        >
                            {['day', 'week', 'month'].map((period) => (
                                <option key={period} value={period}>
                                    {t(labels[period])}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        {t('التاريخ')}
                        <Input
                            type="date"
                            required
                            max={date}
                            value={form.data.date}
                            onChange={(e) =>
                                form.setData('date', e.target.value)
                            }
                        />
                    </label>
                    <Button type="submit" disabled={form.processing}>
                        {t('إنشاء الملخص أو فتح المحفوظ')}
                    </Button>
                </form>
                {Object.values(form.errors).map((error) => (
                    <p role="alert" key={error}>
                        {t(error)}
                    </p>
                ))}
            </section>
            <section className="company-panel">
                <h2 className="company-section-title">
                    <FileChartColumn size={19} />
                    {t('الأرشيف المحفوظ')}
                </h2>
                {summaries.data.length === 0 ? (
                    <p className="company-empty">{t('لم يُنشأ ملخص بعد')}</p>
                ) : (
                    summaries.data.map((summary) => (
                        <Link
                            key={summary.id}
                            className="company-archive-row"
                            href={`/tenants/${tenantId}/summaries/${summary.id}`}
                        >
                            <div>
                                <strong>{t(labels[summary.period])}</strong>
                                <p dir="ltr">
                                    {summary.period_start} —{' '}
                                    {summary.period_end}
                                </p>
                            </div>
                            <span>
                                {t(labels[summary.status] ?? summary.status)}
                            </span>
                        </Link>
                    ))
                )}
            </section>
            <nav className="company-actions">
                {summaries.prev_page_url && (
                    <Link href={summaries.prev_page_url}>{t('السابق')}</Link>
                )}
                {summaries.next_page_url && (
                    <Link href={summaries.next_page_url}>{t('التالي')}</Link>
                )}
            </nav>
        </CompanyLayout>
    );
}
