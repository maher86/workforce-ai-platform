import { Link, router, useForm } from '@inertiajs/react';
import {
    Building2,
    Check,
    ChevronLeft,
    ChevronRight,
    CirclePause,
    LoaderCircle,
    Power,
    Search,
    Stethoscope,
} from 'lucide-react';
import { useRef, useState } from 'react';
import PlatformLayout from '@/components/platform-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useUiLocale } from '@/hooks/use-ui-locale';

type Company = {
    id: number;
    name: string;
    created_at: string;
    suspended_at: string | null;
};
type Props = {
    companies: {
        data: Company[];
        total: number;
        from: number | null;
        to: number | null;
        links: { url: string | null; label: string; active: boolean }[];
    };
    companySummary: { total: number; active: number; inactive: number };
    search: string;
};
type Selection = { company: Company; mode: 'access' | 'diagnostics' };

export default function Platform({ companies, companySummary, search }: Props) {
    const { t, locale, direction } = useUiLocale();
    const [query, setQuery] = useState(search);
    const [selected, setSelected] = useState<Selection | null>(null);
    const trigger = useRef<HTMLButtonElement | null>(null);
    const diagnostic = useForm({ reason: '' });
    const status = useForm({
        active: true,
        expected_active: true,
        confirmed: true,
    });
    const busy = status.processing || diagnostic.processing;
    const count = new Intl.NumberFormat(locale);
    const date = new Intl.DateTimeFormat(locale === 'ar' ? 'ar-AE' : 'en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'Asia/Dubai',
    });
    const open = (
        company: Company,
        mode: Selection['mode'],
        element: HTMLButtonElement,
    ) => {
        trigger.current = element;
        diagnostic.reset();
        diagnostic.clearErrors();
        status.clearErrors();
        setSelected({ company, mode });
    };
    const stats = [
        {
            label: 'إجمالي الشركات',
            value: companySummary.total,
            icon: Building2,
            modifier: '',
        },
        {
            label: 'الشركات المفعّلة',
            value: companySummary.active,
            icon: Check,
            modifier: 'is-active',
        },
        {
            label: 'الشركات المعطّلة',
            value: companySummary.inactive,
            icon: CirclePause,
            modifier: 'is-inactive',
        },
    ];
    const Previous = direction === 'rtl' ? ChevronRight : ChevronLeft;
    const Next = direction === 'rtl' ? ChevronLeft : ChevronRight;
    return (
        <PlatformLayout
            title={t('الشركات')}
            description={t('إدارة وصول الشركات ومتابعة الدعم من مكان واحد.')}
        >
            <section className="platform-stats" aria-label={t('ملخص الشركات')}>
                {stats.map(({ label, value, icon: Icon, modifier }) => (
                    <article key={label} className="platform-stat">
                        <div>
                            <p>{t(label)}</p>
                            <strong>{count.format(value)}</strong>
                        </div>
                        <span className={`platform-stat-icon ${modifier}`}>
                            <Icon size={21} aria-hidden="true" />
                        </span>
                    </article>
                ))}
            </section>
            <section
                className="platform-directory"
                aria-labelledby="company-directory-title"
            >
                <div className="platform-directory-toolbar">
                    <h2 id="company-directory-title">
                        {t('دليل الشركات')}
                        <span className="platform-result-count">
                            {count.format(companies.total)}
                        </span>
                    </h2>
                    <form
                        role="search"
                        className="platform-search"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.get(
                                '/platform',
                                { search: query.trim() },
                                { preserveState: true, preserveScroll: true },
                            );
                        }}
                    >
                        <label className="platform-search-input">
                            <Search size={17} aria-hidden="true" />
                            <span className="sr-only">
                                {t('البحث عن شركة')}
                            </span>
                            <input
                                type="search"
                                maxLength={120}
                                value={query}
                                onChange={(event) =>
                                    setQuery(event.target.value)
                                }
                                placeholder={t('البحث باسم الشركة')}
                            />
                        </label>
                        <Button type="submit">{t('بحث')}</Button>
                    </form>
                </div>
                {companies.data.length > 0 ? (
                    <div role="table" aria-label={t('الشركات')}>
                        <div
                            role="row"
                            className="platform-table-row platform-table-head"
                        >
                            <span role="columnheader">{t('الشركة')}</span>
                            <span role="columnheader">{t('حالة الوصول')}</span>
                            <span
                                role="columnheader"
                                className="platform-company-date"
                            >
                                {t('تاريخ الانضمام')}
                            </span>
                            <span role="columnheader" className="text-end">
                                {t('الإجراءات')}
                            </span>
                        </div>
                        {companies.data.map((company) => (
                            <div
                                role="row"
                                className="platform-table-row platform-company-row"
                                key={company.id}
                            >
                                <div role="cell" className="platform-company">
                                    <span className="platform-company-icon">
                                        <Building2
                                            size={19}
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <div className="min-w-0">
                                        <h3
                                            className="platform-company-name"
                                            title={company.name}
                                        >
                                            <bdi>{company.name}</bdi>
                                        </h3>
                                        <p className="platform-company-label">
                                            {t('مساحة شركة مستقلة')}
                                        </p>
                                    </div>
                                </div>
                                <div
                                    role="cell"
                                    className="platform-company-status"
                                >
                                    <span
                                        className={`platform-status ${company.suspended_at ? 'is-inactive' : ''}`}
                                    >
                                        {t(
                                            company.suspended_at
                                                ? 'غير مفعّلة'
                                                : 'مفعّلة',
                                        )}
                                    </span>
                                </div>
                                <div
                                    role="cell"
                                    className="platform-company-date"
                                >
                                    <time dateTime={company.created_at}>
                                        {date.format(
                                            new Date(company.created_at),
                                        )}
                                    </time>
                                </div>
                                <div
                                    role="cell"
                                    className="platform-row-actions"
                                >
                                    <Button
                                        variant="ghost"
                                        className="platform-diagnostics-button"
                                        disabled={busy}
                                        onClick={(event) =>
                                            open(
                                                company,
                                                'diagnostics',
                                                event.currentTarget,
                                            )
                                        }
                                        aria-label={`${t('تشخيص تقني')} · ${company.name}`}
                                    >
                                        <Stethoscope size={15} />
                                        {t('تشخيص')}
                                    </Button>
                                    <Button
                                        variant="outline"
                                        disabled={busy}
                                        onClick={(event) =>
                                            open(
                                                company,
                                                'access',
                                                event.currentTarget,
                                            )
                                        }
                                        aria-label={`${t(company.suspended_at ? 'تفعيل الشركة' : 'تعطيل الشركة')} · ${company.name}`}
                                    >
                                        <Power size={14} />
                                        {t(
                                            company.suspended_at
                                                ? 'تفعيل'
                                                : 'تعطيل',
                                        )}
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>
                ) : (
                    <div className="platform-empty">
                        <Building2 size={34} aria-hidden="true" />
                        <h3>
                            {t(
                                search
                                    ? 'لا توجد شركات مطابقة'
                                    : 'لا توجد شركات بعد',
                            )}
                        </h3>
                        <p>
                            {t(
                                search
                                    ? 'جرّب اسمًا آخر أو امسح البحث لعرض كل الشركات.'
                                    : 'ستظهر الشركات المسجّلة هنا.',
                            )}
                        </p>
                        {search && (
                            <Button
                                variant="link"
                                onClick={() => {
                                    setQuery('');
                                    router.get('/platform');
                                }}
                            >
                                {t('عرض كل الشركات')}
                            </Button>
                        )}
                    </div>
                )}
                <div className="platform-pagination">
                    <p>
                        {t('عرض {from}–{to} من {total}', {
                            from: count.format(companies.from ?? 0),
                            to: count.format(companies.to ?? 0),
                            total: count.format(companies.total),
                        })}
                    </p>
                    {companies.links.length > 3 && (
                        <nav aria-label={t('صفحات الشركات')}>
                            {companies.links.map((item, index) => {
                                const label =
                                    index === 0
                                        ? t('السابق')
                                        : index === companies.links.length - 1
                                          ? t('التالي')
                                          : item.label.replace(/&[^;]+;/g, '');
                                const contents =
                                    index === 0 ? (
                                        <Previous size={15} />
                                    ) : index === companies.links.length - 1 ? (
                                        <Next size={15} />
                                    ) : (
                                        label
                                    );
                                return item.url ? (
                                    <Link
                                        key={index}
                                        href={item.url}
                                        aria-label={label}
                                        aria-current={
                                            item.active ? 'page' : undefined
                                        }
                                    >
                                        {contents}
                                    </Link>
                                ) : (
                                    <span
                                        key={index}
                                        aria-label={label}
                                        aria-disabled="true"
                                    >
                                        {contents}
                                    </span>
                                );
                            })}
                        </nav>
                    )}
                </div>
            </section>
            <Dialog
                open={selected !== null}
                onOpenChange={(value) => {
                    if (!value && !busy) setSelected(null);
                }}
            >
                <DialogContent
                    dir={direction}
                    className="platform-dialog"
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        trigger.current?.focus();
                    }}
                >
                    <DialogTitle>
                        {t(
                            selected?.mode === 'diagnostics'
                                ? 'تشخيص تقني'
                                : selected?.company.suspended_at
                                  ? 'تفعيل الشركة'
                                  : 'تعطيل الشركة',
                        )}
                    </DialogTitle>
                    <DialogDescription className="platform-dialog-company">
                        <bdi>{selected?.company.name}</bdi>
                    </DialogDescription>
                    {selected?.mode === 'diagnostics' ? (
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                diagnostic.post(
                                    `/platform/companies/${selected.company.id}/diagnostics`,
                                    { onSuccess: () => setSelected(null) },
                                );
                            }}
                        >
                            <p className="platform-dialog-description">
                                {t(
                                    'قراءة مؤشرات تقنية فقط لمدة 15 دقيقة، مع سجل تدقيق.',
                                )}
                            </p>
                            <label>
                                {t('سبب جلسة الدعم')}
                                <Input
                                    autoFocus
                                    required
                                    minLength={10}
                                    maxLength={500}
                                    value={diagnostic.data.reason}
                                    onChange={(event) =>
                                        diagnostic.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    placeholder={t(
                                        'رقم تذكرة أو وصف تقني، دون بيانات موظفين',
                                    )}
                                    aria-invalid={Boolean(
                                        diagnostic.errors.reason,
                                    )}
                                    aria-describedby={
                                        diagnostic.errors.reason
                                            ? 'diagnostic-reason-error'
                                            : undefined
                                    }
                                />
                            </label>
                            {diagnostic.errors.reason && (
                                <p
                                    id="diagnostic-reason-error"
                                    role="alert"
                                    className="platform-dialog-error"
                                >
                                    {diagnostic.errors.reason}
                                </p>
                            )}
                            <div className="platform-dialog-actions">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={busy}
                                    onClick={() => setSelected(null)}
                                >
                                    {t('إلغاء')}
                                </Button>
                                <Button disabled={busy}>
                                    {busy && (
                                        <LoaderCircle
                                            size={15}
                                            className="animate-spin"
                                        />
                                    )}
                                    {t('بدء التشخيص')}
                                </Button>
                            </div>
                        </form>
                    ) : (
                        selected && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    const active =
                                        selected.company.suspended_at === null;
                                    status.transform(() => ({
                                        active: !active,
                                        expected_active: active,
                                        confirmed: true,
                                    }));
                                    status.post(
                                        `/platform/companies/${selected.company.id}/status`,
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => setSelected(null),
                                        },
                                    );
                                }}
                            >
                                <p className="platform-dialog-description">
                                    {t(
                                        selected.company.suspended_at
                                            ? 'سيُستعاد وصول حسابات الشركة المفعّلة وأجهزتها المعتمدة.'
                                            : 'سيتوقف دخول حسابات هذه الشركة مؤقتًا. ستبقى بياناتها وتقاريرها محفوظة، ويمكن إعادة تفعيلها لاحقًا.',
                                    )}
                                </p>
                                {Object.values(status.errors).length > 0 && (
                                    <p
                                        role="alert"
                                        className="platform-dialog-error"
                                    >
                                        {Object.values(status.errors).join(' ')}
                                    </p>
                                )}
                                <div className="platform-dialog-actions">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() => setSelected(null)}
                                    >
                                        {t('إلغاء')}
                                    </Button>
                                    <Button
                                        className={
                                            selected.company.suspended_at
                                                ? undefined
                                                : 'platform-deactivate'
                                        }
                                        disabled={busy}
                                    >
                                        {busy && (
                                            <LoaderCircle
                                                size={15}
                                                className="animate-spin"
                                            />
                                        )}
                                        {t(
                                            selected.company.suspended_at
                                                ? 'تفعيل الشركة'
                                                : 'تأكيد التعطيل',
                                        )}
                                    </Button>
                                </div>
                            </form>
                        )
                    )}
                </DialogContent>
            </Dialog>
        </PlatformLayout>
    );
}
