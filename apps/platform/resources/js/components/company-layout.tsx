import { Head, Link } from '@inertiajs/react';
import { Clock3, FileText, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import ManagerLanguageSwitch from '@/components/manager-language-switch';
import { useUiLocale } from '@/hooks/use-ui-locale';

export default function CompanyLayout({
    tenantId,
    title,
    children,
}: {
    tenantId: number;
    title: string;
    children: ReactNode;
}) {
    const { t, locale, direction } = useUiLocale();
    return (
        <main
            className="company-workspace workforce-surface manager-surface"
            dir={direction}
            lang={locale}
        >
            <Head title={title} />
            <header className="company-topbar print:hidden">
                <Link
                    href={`/tenants/${tenantId}/reports`}
                    className="company-brand"
                >
                    Team Recap
                </Link>
                <nav aria-label={t('لوحة المدير')}>
                    <Link href={`/tenants/${tenantId}/reports`}>
                        <FileText size={17} />
                        {t('التقارير')}
                    </Link>
                    <Link href={`/tenants/${tenantId}/team`}>
                        <Users size={17} />
                        {t('الفريق')}
                    </Link>
                    <Link href={`/tenants/${tenantId}/attendance`}>
                        <Clock3 size={17} />
                        {t('الحضور والدوام')}
                    </Link>
                    <ManagerLanguageSwitch />
                </nav>
            </header>
            <div className="company-body">
                <h1 className="company-page-title">{title}</h1>
                {children}
            </div>
        </main>
    );
}
