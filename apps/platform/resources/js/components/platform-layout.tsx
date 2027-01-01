import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Building2,
    ChevronRight,
    LogOut,
    ShieldCheck,
    Settings2,
} from 'lucide-react';
import type { ReactNode } from 'react';
import ManagerLanguageSwitch from '@/components/manager-language-switch';
import { useUiLocale } from '@/hooks/use-ui-locale';

export default function PlatformLayout({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    const { t, locale, direction } = useUiLocale();
    const name = usePage<{ auth: { user: { name: string } } }>().props.auth
        ?.user?.name;
    return (
        <div className="platform-console" dir={direction} lang={locale}>
            <Head title={title} />
            <aside className="platform-sidebar">
                <Link href="/platform" className="platform-brand">
                    <span className="platform-brand-mark">
                        <ShieldCheck size={21} />
                    </span>
                    <span dir="ltr">
                        Team Recap
                        <span className="platform-brand-caption">
                            {t('إدارة المنصة')}
                        </span>
                    </span>
                </Link>
                <p className="platform-nav-label">{t('مساحة الإدارة')}</p>
                <nav
                    aria-label={t('إدارة المنصة')}
                    className="platform-navigation"
                >
                    <Link
                        href="/platform"
                        className="is-selected"
                        aria-current="page"
                    >
                        <Building2 size={18} />
                        {t('الشركات')}
                        <ChevronRight
                            size={15}
                            className="platform-nav-chevron"
                        />
                    </Link>
                    <Link href="/settings/security">
                        <Settings2 size={18} />
                        {t('الأمان والإعدادات')}
                    </Link>
                </nav>
                <div className="platform-identity">
                    <span className="platform-identity-icon">
                        <ShieldCheck size={19} />
                    </span>
                    <span>
                        <strong>
                            <bdi>{name ?? 'Super Admin'}</bdi>
                        </strong>
                        <small>Super Admin</small>
                    </span>
                </div>
            </aside>
            <div className="platform-main">
                <header className="platform-header">
                    <div>
                        <p className="platform-eyebrow">
                            {t('لوحة إدارة المنصة')}
                        </p>
                        <h1>{title}</h1>
                        <p className="platform-description">{description}</p>
                    </div>
                    <div className="platform-header-actions">
                        <ManagerLanguageSwitch className="platform-language" />
                        <button
                            type="button"
                            className="platform-icon-button"
                            onClick={() => router.post('/logout')}
                            aria-label={t('تسجيل الخروج')}
                            title={t('تسجيل الخروج')}
                        >
                            <LogOut size={19} />
                        </button>
                    </div>
                </header>
                <main className="platform-content">{children}</main>
                <footer className="platform-footer">
                    <span dir="ltr">Team Recap</span>
                    <span>{t('إدارة الشركات')}</span>
                </footer>
            </div>
        </div>
    );
}
