import { Link } from '@inertiajs/react';
import PlatformLayout from '@/components/platform-layout';
import { useUiLocale } from '@/hooks/use-ui-locale';

type Props = {
    company: { id: number; name: string };
    reason: string;
    expiresAt: string;
    summary: {
        employees: number;
        reports: number;
        processing: number;
        failed: number;
    };
    failures: {
        id: number;
        status: string;
        failure_code: string | null;
        created_at: string;
    }[];
};
export default function Diagnostics({
    company,
    reason,
    expiresAt,
    summary,
    failures,
}: Props) {
    const { t, locale } = useUiLocale();
    return (
        <PlatformLayout title={t('تشخيص تقني')} description={company.name}>
            <Link
                href="/platform"
                className="inline-block rounded-xl border bg-white px-4 py-3"
            >
                {t('العودة للشركات')}
            </Link>
            <section className="platform-detail-panel space-y-3">
                <p>{reason}</p>
                <p className="text-sm text-slate-500">
                    {t('تنتهي الجلسة')}:{' '}
                    {new Date(expiresAt).toLocaleString(
                        locale === 'ar' ? 'ar-AE' : 'en-GB',
                        { timeZone: 'Asia/Dubai' },
                    )}
                </p>
                <p className="text-sm text-slate-500">
                    {t(
                        'لا تظهر تسجيلات الموظفين أو نصوصهم أو صورهم في هذه اللوحة.',
                    )}
                </p>
            </section>
            <section className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                {Object.entries(summary).map(([key, value]) => (
                    <div key={key} className="platform-detail-panel">
                        <strong className="text-3xl">{value}</strong>
                        <p className="mt-2 text-sm">
                            {t(
                                (
                                    {
                                        employees: 'الموظفون',
                                        reports: 'التقارير',
                                        processing: 'قيد المعالجة',
                                        failed: 'تعذّر التحويل',
                                    } as Record<string, string>
                                )[key],
                            )}
                        </p>
                    </div>
                ))}
            </section>
            <section className="platform-detail-panel">
                <h2 className="mb-4 font-bold">{t('أحدث الأخطاء التقنية')}</h2>
                {failures.length === 0 ? (
                    <p className="text-slate-500">{t('لا توجد أخطاء')}</p>
                ) : (
                    <ul className="divide-y">
                        {failures.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center justify-between gap-3 py-3"
                            >
                                <span>#{item.id}</span>
                                <code>{item.failure_code ?? 'UNKNOWN'}</code>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </PlatformLayout>
    );
}
