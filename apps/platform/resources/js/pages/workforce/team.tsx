import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    FileText,
    LogOut,
    Plus,
    QrCode,
    Users,
    ShieldCheck,
    Search,
    Unplug,
    Eye,
    EyeOff,
} from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import { useState } from 'react';
import ManagerLanguageSwitch from '@/components/manager-language-switch';
import EmployeeProfileEditor from '@/components/employee-profile-editor';
import EmployeeAppDownload from '@/components/employee-app-download';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useUiLocale } from '@/hooks/use-ui-locale';

type Employee = {
    id: number;
    name: string;
    phone: string | null;
    photoUrl: string | null;
    active: boolean;
    devices: number;
    deviceId: number | null;
};
type Props = {
    workspaces: { id: number; name: string }[];
    selectedTenant: number | null;
    employees: Employee[];
    employeePages: {
        total: number;
        from: number | null;
        to: number | null;
        previous: string | null;
        next: string | null;
    } | null;
    search: string;
    visibility: 'visible' | 'hidden';
    summary: { employees: number } | null;
    activation: {
        name: string;
        url: string;
        deviceMode?: 'android' | 'browser';
    } | null;
    canManageManagers: boolean;
    managers: { id: number; name: string; active: boolean }[];
    managerAdded: boolean;
    androidDownloadUrl: string;
};

export default function Team({
    workspaces,
    selectedTenant,
    employees,
    employeePages,
    search: initialSearch,
    visibility,
    summary,
    activation,
    canManageManagers,
    managers,
    managerAdded,
    androidDownloadUrl,
}: Props) {
    const { t, locale, direction } = useUiLocale();
    const company = workspaces.find((item) => item.id === selectedTenant);
    const workspace = useForm({ name: '' });
    const employee = useForm({ name: '', phone: '', device_mode: 'android' });
    const manager = useForm({ name: '', email: '', password: '' });
    const removal = useForm({ membership: '', password: '' });
    const [showAdd, setShowAdd] = useState(
        visibility !== 'hidden' &&
            (employeePages?.total ?? employees.length) === 0 &&
            !initialSearch,
    );
    const [search, setSearch] = useState(initialSearch);
    const [hiddenUrl, setHiddenUrl] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [leaving, setLeaving] = useState<Employee | null>(null);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const visible = activation && activation.url !== hiddenUrl;
    const access = (
        url: string,
        data: Record<string, string | number | boolean> = {},
    ) => {
        if (busy) return;
        router.post(url, data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => setLeaving(null),
        });
    };
    const activate = (person: Employee) => {
        const base = `/tenants/${selectedTenant}/employees/${person.id}`;
        if (person.deviceId) {
            if (
                !window.confirm(
                    t(
                        'سيُلغى دخول الجهاز الحالي فورًا ويصدر رمز للجهاز الجديد. هل تريد نقل الحساب؟',
                    ),
                )
            )
                return;
            access(`${base}/transfer`, {
                confirmed: true,
                expected_device_id: person.deviceId,
                device_mode: 'android',
            });
        } else access(`${base}/invite`, { device_mode: 'android' });
    };
    return (
        <main
            dir={direction}
            lang={locale}
            className="workforce-surface manager-surface mx-auto min-h-svh w-full max-w-6xl space-y-6 p-4 sm:p-6"
        >
            <Head
                title={
                    company
                        ? `${company.name} · ${t('الفريق')}`
                        : t('إنشاء شركتك')
                }
            />
            <header className="manager-hero flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-3">
                    <Users className="text-orange-300" size={32} />
                    <div>
                        <p className="text-sm text-slate-300">
                            {company?.name ?? 'Workforce'}
                        </p>
                        <h1 className="text-2xl font-bold">
                            {t(company ? 'الفريق' : 'إنشاء شركتك')}
                        </h1>
                    </div>
                </div>
                <nav
                    className="team-toolbar flex flex-wrap items-center gap-2"
                    aria-label={t('لوحة المدير')}
                >
                    {selectedTenant && (
                        <Link
                            href={`/tenants/${selectedTenant}/attendance`}
                            className="flex items-center gap-2 rounded-xl border border-white/30 px-4 py-3"
                        >
                            {t('الحضور والدوام')}
                        </Link>
                    )}
                    {selectedTenant && (
                        <Link
                            href={`/tenants/${selectedTenant}/reports`}
                            className="flex items-center gap-2 rounded-xl border border-white/30 px-4 py-3"
                        >
                            <FileText size={18} />
                            {t('التقارير')}
                        </Link>
                    )}
                    <ManagerLanguageSwitch className="border-white/30 text-white" />
                    <button
                        type="button"
                        aria-label={t('تسجيل الخروج')}
                        onClick={() => router.post('/logout')}
                        className="rounded-xl border border-white/30 p-3"
                    >
                        <LogOut size={20} />
                    </button>
                </nav>
            </header>
            {!selectedTenant && (
                <section className="mx-auto max-w-xl space-y-5 rounded-3xl border bg-white p-7">
                    <h2 className="text-xl font-bold">
                        {t('مساحة خاصة بشركتك')}
                    </h2>
                    <p className="text-slate-500">
                        {t('أنت المدير الأول. أنشئ الشركة ثم أضف فريقك.')}
                    </p>
                    <form
                        className="space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            workspace.post('/tenants');
                        }}
                    >
                        <Label htmlFor="company-name">{t('اسم الشركة')}</Label>
                        <Input
                            id="company-name"
                            required
                            maxLength={120}
                            value={workspace.data.name}
                            onChange={(event) =>
                                workspace.setData('name', event.target.value)
                            }
                        />
                        <InputError message={workspace.errors.name} />
                        <Button disabled={workspace.processing}>
                            {t('إنشاء الشركة')}
                        </Button>
                    </form>
                </section>
            )}
            {selectedTenant && (
                <>
                    <section className="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-white bg-white/80 p-5">
                        <div>
                            <h2 className="text-xl font-bold">
                                {t('الموظفون')}{' '}
                                <span className="text-slate-400">
                                    {summary?.employees ?? 0}
                                </span>
                            </h2>
                            <p className="mt-1 text-sm text-slate-500">
                                {t(
                                    'أضف الموظف، ثبّت التطبيق، ثم امسح رمز التفعيل داخل التطبيق.',
                                )}
                            </p>
                        </div>
                        <div className="team-toolbar flex flex-wrap items-center gap-2">
                            <EmployeeAppDownload url={androidDownloadUrl} />
                            <Button
                                type="button"
                                onClick={() => setShowAdd(!showAdd)}
                                aria-expanded={showAdd}
                            >
                                <Plus size={18} />
                                {t('إضافة موظف')}
                            </Button>
                        </div>
                    </section>
                    {showAdd && (
                        <form
                            id="add-employee"
                            className="grid gap-4 rounded-3xl border bg-white p-5 sm:grid-cols-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                employee.post(
                                    `/tenants/${selectedTenant}/employees`,
                                    {
                                        onSuccess: () => {
                                            employee.reset();
                                            setShowAdd(false);
                                        },
                                    },
                                );
                            }}
                        >
                            <div className="space-y-2">
                                <Label htmlFor="employee-name">
                                    {t('اسم الموظف')}
                                </Label>
                                <Input
                                    id="employee-name"
                                    autoFocus
                                    required
                                    maxLength={120}
                                    value={employee.data.name}
                                    onChange={(event) =>
                                        employee.setData(
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={employee.errors.name} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="employee-phone">
                                    {t('رقم الهاتف مع رمز الدولة')}
                                </Label>
                                <Input
                                    id="employee-phone"
                                    type="tel"
                                    dir="ltr"
                                    placeholder="+971501234567"
                                    maxLength={16}
                                    value={employee.data.phone}
                                    onChange={(event) =>
                                        employee.setData(
                                            'phone',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={employee.errors.phone} />
                            </div>
                            <p className="text-sm text-slate-500">
                                {t(
                                    'الهاتف للتواصل وWhatsApp لاحقًا؛ الدخول الآن عبر تطبيق Android فقط.',
                                )}
                            </p>
                            <Button disabled={employee.processing}>
                                <QrCode size={18} />
                                {t('إضافة وإظهار QR')}
                            </Button>
                        </form>
                    )}
                    {Object.keys(errors).length > 0 && !showAdd && (
                        <p
                            role="alert"
                            className="rounded-xl bg-red-50 p-4 text-red-800"
                        >
                            {Object.values(errors).join(' ')}
                        </p>
                    )}
                    <form
                        role="search"
                        aria-label={t('البحث عن موظف')}
                        className="space-y-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.get(
                                `/tenants/${selectedTenant}/team`,
                                { search: search.trim(), visibility },
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <Label
                            htmlFor="employee-search"
                            className="text-sm font-semibold text-slate-700"
                        >
                            {t('البحث عن موظف')}
                        </Label>
                        <div className="flex items-center gap-2">
                            <div className="relative min-w-0 flex-1">
                                <Search
                                    size={21}
                                    aria-hidden="true"
                                    className="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-orange-500"
                                />
                                <Input
                                    id="employee-search"
                                    type="search"
                                    className="h-14 rounded-2xl border-slate-200 bg-white ps-12 text-base shadow-sm focus-visible:border-orange-400 focus-visible:ring-orange-100"
                                    aria-label={t('البحث بالاسم أو الهاتف')}
                                    placeholder={t('البحث بالاسم أو الهاتف')}
                                    value={search}
                                    maxLength={120}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </div>
                            <Button
                                type="submit"
                                className="h-14 shrink-0 rounded-2xl"
                                aria-label={t('البحث عن موظف')}
                            >
                                <Search aria-hidden="true" size={21} />
                            </Button>
                        </div>
                    </form>
                    <nav
                        className="flex flex-wrap gap-2"
                        aria-label={t('عرض الموظفين')}
                    >
                        {(['visible', 'hidden'] as const).map((value) => (
                            <Link
                                key={value}
                                href={`/tenants/${selectedTenant}/team?visibility=${value}`}
                                aria-current={
                                    visibility === value ? 'page' : undefined
                                }
                                className={`inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 py-2 text-sm ${visibility === value ? 'bg-slate-900 text-white' : 'bg-white text-slate-800'}`}
                            >
                                {value === 'hidden' ? (
                                    <EyeOff size={18} />
                                ) : (
                                    <Eye size={18} />
                                )}
                                {t(
                                    value === 'hidden'
                                        ? 'الموظفون المخفيون'
                                        : 'الموظفون الظاهرون',
                                )}
                            </Link>
                        ))}
                    </nav>
                    <p className="text-sm text-slate-600">
                        {t(
                            'الإخفاء يغيّر عرض لوحة التحكم فقط. لا يعطّل الهاتف ولا يحذف التقارير.',
                        )}
                    </p>
                    <section
                        className="grid gap-4 md:grid-cols-2"
                        aria-label={t('الموظفون')}
                    >
                        {employees.map((person) => (
                            <article
                                key={person.id}
                                className="space-y-4 rounded-3xl border border-white bg-white/85 p-5 shadow-sm"
                            >
                                <div className="flex items-center gap-3">
                                    <Link
                                        href={`/tenants/${selectedTenant}/employees/${person.id}/reports`}
                                        className="flex min-w-0 flex-1 items-center gap-3"
                                    >
                                        {person.photoUrl ? (
                                            <img
                                                src={person.photoUrl}
                                                alt={t('صورة الموظف')}
                                                loading="lazy"
                                                className="size-16 rounded-full object-cover"
                                            />
                                        ) : (
                                            <span className="grid size-16 shrink-0 place-items-center rounded-full bg-orange-50 text-xl font-bold text-orange-700">
                                                {person.name.slice(0, 1)}
                                            </span>
                                        )}
                                        <div className="min-w-0">
                                            <h3 className="truncate text-lg font-bold">
                                                {person.name}
                                            </h3>
                                            {person.phone && (
                                                <p
                                                    dir="ltr"
                                                    className="text-start text-sm text-slate-500"
                                                >
                                                    {person.phone}
                                                </p>
                                            )}
                                            <p
                                                className={`mt-1 text-sm ${person.active && person.devices ? 'text-emerald-700' : 'text-slate-500'}`}
                                            >
                                                {t(
                                                    !person.active
                                                        ? 'الوصول متوقف'
                                                        : person.devices
                                                          ? 'الهاتف مرتبط'
                                                          : 'بانتظار تفعيل الهاتف',
                                                )}
                                            </p>
                                        </div>
                                    </Link>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Link
                                        href={`/tenants/${selectedTenant}/employees/${person.id}/summaries`}
                                        className="inline-flex min-h-11 items-center gap-2 rounded-lg border px-4 text-sm"
                                    >
                                        <FileText size={17} />
                                        {t('ملخصات الموظف')}
                                    </Link>
                                    <Button
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() =>
                                            access(
                                                `/tenants/${selectedTenant}/employees/${person.id}/visibility`,
                                                {
                                                    hidden:
                                                        visibility !== 'hidden',
                                                },
                                            )
                                        }
                                    >
                                        {visibility === 'hidden' ? (
                                            <Eye size={18} />
                                        ) : (
                                            <EyeOff size={18} />
                                        )}
                                        {t(
                                            visibility === 'hidden'
                                                ? 'إظهار في لوحة التحكم'
                                                : 'إخفاء من لوحة التحكم',
                                        )}
                                    </Button>
                                    {person.active ? (
                                        <Button
                                            variant={
                                                person.deviceId
                                                    ? 'outline'
                                                    : 'default'
                                            }
                                            disabled={busy}
                                            onClick={() => activate(person)}
                                        >
                                            <QrCode size={18} />
                                            {t(
                                                person.deviceId
                                                    ? 'نقل إلى هاتف جديد'
                                                    : 'تفعيل الهاتف',
                                            )}
                                        </Button>
                                    ) : (
                                        <Button
                                            variant="outline"
                                            disabled={busy}
                                            onClick={() =>
                                                access(
                                                    `/tenants/${selectedTenant}/employees/${person.id}/enable`,
                                                    { device_mode: 'android' },
                                                )
                                            }
                                        >
                                            {t('إعادة التفعيل')}
                                        </Button>
                                    )}
                                    <Link
                                        href={`/tenants/${selectedTenant}/employees/${person.id}/reports`}
                                        className="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm"
                                    >
                                        <FileText size={17} />
                                        {t('التقارير')}
                                    </Link>
                                </div>
                                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                                    <EmployeeProfileEditor
                                        tenant={selectedTenant}
                                        employee={person}
                                    />
                                    {person.active && (
                                        <button
                                            type="button"
                                            disabled={busy}
                                            onClick={() => setLeaving(person)}
                                            className="inline-flex min-h-11 items-center gap-2 rounded-xl px-2 text-sm font-medium text-red-700 underline-offset-4 hover:bg-red-50 hover:underline focus-visible:outline-2 focus-visible:outline-red-400 disabled:opacity-50"
                                        >
                                            <Unplug
                                                size={16}
                                                aria-hidden="true"
                                            />
                                            {t('إنهاء الوصول وفصل الهاتف')}
                                        </button>
                                    )}
                                </div>
                            </article>
                        ))}
                    </section>
                    {employees.length === 0 && (
                        <p className="p-6 text-center text-slate-500">
                            {t(
                                visibility === 'hidden' && !initialSearch
                                    ? 'لا يوجد موظفون مخفيون.'
                                    : initialSearch ||
                                        (employeePages?.total ?? 0) > 0
                                      ? 'لا توجد نتائج'
                                      : 'أضف أول موظف للبدء.',
                            )}
                        </p>
                    )}
                    {employeePages && (
                        <nav
                            aria-label={t('الموظفون')}
                            className="flex flex-wrap items-center justify-center gap-3"
                        >
                            {employeePages.previous && (
                                <Link
                                    href={employeePages.previous}
                                    className="inline-flex min-h-11 items-center rounded-xl border bg-white px-4"
                                >
                                    {t('السابق')}
                                </Link>
                            )}
                            <span className="text-sm text-slate-500">
                                {employeePages.from ?? 0}–
                                {employeePages.to ?? 0} {t('من')}{' '}
                                {employeePages.total}
                            </span>
                            {employeePages.next && (
                                <Link
                                    href={employeePages.next}
                                    className="inline-flex min-h-11 items-center rounded-xl border bg-white px-4"
                                >
                                    {t('التالي')}
                                </Link>
                            )}
                            {initialSearch && (
                                <Link
                                    href={`/tenants/${selectedTenant}/team`}
                                    className="inline-flex min-h-11 items-center rounded-xl border bg-white px-4"
                                >
                                    {t('مسح الفلاتر')}
                                </Link>
                            )}
                        </nav>
                    )}
                    {canManageManagers && (
                        <details className="rounded-3xl border bg-white/80 p-5">
                            <summary className="flex cursor-pointer items-center gap-2 font-semibold">
                                <ShieldCheck size={20} />
                                {t('مديرو الشركة')}
                            </summary>
                            <div className="mt-5 space-y-5">
                                <p className="text-sm text-slate-500">
                                    {t(
                                        'أنت مالك الشركة ومديرها الأول. إضافة مدير آخر اختيارية.',
                                    )}
                                </p>
                                {managerAdded && (
                                    <p
                                        role="status"
                                        className="rounded-xl bg-emerald-50 p-3 text-emerald-800"
                                    >
                                        {t(
                                            'أضيف المدير وأُرسل بريد الدخول. للحساب الجديد: تعيين كلمة المرور ثم تأكيد البريد.',
                                        )}
                                    </p>
                                )}
                                <form
                                    className="grid gap-3 sm:grid-cols-2"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        manager.post(
                                            `/tenants/${selectedTenant}/managers`,
                                            {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    manager.reset(),
                                                onFinish: () =>
                                                    manager.reset('password'),
                                            },
                                        );
                                    }}
                                >
                                    <label className="space-y-2">
                                        {t('اسم المدير')}
                                        <Input
                                            required
                                            maxLength={120}
                                            value={manager.data.name}
                                            onChange={(event) =>
                                                manager.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="space-y-2">
                                        {t('بريد المدير')}
                                        <Input
                                            type="email"
                                            required
                                            dir="ltr"
                                            value={manager.data.email}
                                            onChange={(event) =>
                                                manager.setData(
                                                    'email',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="space-y-2">
                                        {t('كلمة مرور حسابك للتأكيد')}
                                        <Input
                                            type="password"
                                            required
                                            autoComplete="current-password"
                                            value={manager.data.password}
                                            onChange={(event) =>
                                                manager.setData(
                                                    'password',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <Button
                                        className="self-end"
                                        disabled={manager.processing}
                                    >
                                        {t('إضافة مدير وإرسال الدعوة')}
                                    </Button>
                                    {Object.values(manager.errors).length >
                                        0 && (
                                        <p
                                            role="alert"
                                            className="text-red-700 sm:col-span-2"
                                        >
                                            {Object.values(manager.errors)
                                                .map((error) => t(error))
                                                .join(' ')}
                                        </p>
                                    )}
                                </form>
                                {managers.length > 0 && (
                                    <form
                                        className="space-y-3 border-t pt-4"
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            if (
                                                window.confirm(
                                                    t(
                                                        'إيقاف صلاحية هذا المدير في هذه المؤسسة؟',
                                                    ),
                                                )
                                            )
                                                removal.post(
                                                    `/tenants/${selectedTenant}/managers/${removal.data.membership}/disable`,
                                                    {
                                                        preserveScroll: true,
                                                        onFinish: () =>
                                                            removal.reset(
                                                                'password',
                                                            ),
                                                    },
                                                );
                                        }}
                                    >
                                        <label className="block">
                                            {t('إيقاف مدير')}
                                            <select
                                                required
                                                value={removal.data.membership}
                                                onChange={(event) =>
                                                    removal.setData(
                                                        'membership',
                                                        event.target.value,
                                                    )
                                                }
                                                className="mt-2 w-full rounded-xl border p-3"
                                            >
                                                <option value="">
                                                    {t('اختر المدير')}
                                                </option>
                                                {managers
                                                    .filter(
                                                        (item) => item.active,
                                                    )
                                                    .map((item) => (
                                                        <option
                                                            key={item.id}
                                                            value={item.id}
                                                        >
                                                            {item.name}
                                                        </option>
                                                    ))}
                                            </select>
                                        </label>
                                        <label className="block">
                                            {t('كلمة مرور حسابك للتأكيد')}
                                            <Input
                                                type="password"
                                                required
                                                autoComplete="current-password"
                                                value={removal.data.password}
                                                onChange={(event) =>
                                                    removal.setData(
                                                        'password',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <Button
                                            variant="destructive"
                                            disabled={
                                                removal.processing ||
                                                !removal.data.membership
                                            }
                                        >
                                            {t('إيقاف صلاحية المدير')}
                                        </Button>
                                        {Object.values(removal.errors).length >
                                            0 && (
                                            <p
                                                role="alert"
                                                className="text-red-700"
                                            >
                                                {Object.values(
                                                    removal.errors,
                                                ).join(' ')}
                                            </p>
                                        )}
                                    </form>
                                )}
                            </div>
                        </details>
                    )}
                </>
            )}
            <Dialog
                open={leaving !== null}
                onOpenChange={(open) => {
                    if (!open && !busy) setLeaving(null);
                }}
            >
                <DialogContent
                    dir={direction}
                    lang={locale}
                    className="rounded-3xl bg-white sm:max-w-md"
                >
                    <span className="grid size-12 place-items-center rounded-2xl bg-red-50 text-red-600">
                        <Unplug size={24} aria-hidden="true" />
                    </span>
                    <DialogTitle>{t('إنهاء وصول الموظف؟')}</DialogTitle>
                    <DialogDescription className="leading-7">
                        {leaving?.name}
                        <br />
                        {t(
                            'سيُفصل هاتفه ويتوقف وصوله للتطبيق. تبقى تقاريره وبياناته السابقة محفوظة، ويمكن إعادة تفعيله لاحقًا.',
                        )}
                    </DialogDescription>
                    {Object.keys(errors).length > 0 && (
                        <p role="alert" className="text-sm text-red-700">
                            {Object.values(errors).join(' ')}
                        </p>
                    )}
                    <div className="flex flex-wrap gap-3">
                        <Button
                            variant="destructive"
                            disabled={busy}
                            className="gap-2 rounded-xl"
                            onClick={() => {
                                if (leaving)
                                    access(
                                        `/tenants/${selectedTenant}/employees/${leaving.id}/revoke`,
                                        { disable: true },
                                    );
                            }}
                        >
                            <Unplug size={17} aria-hidden="true" />
                            {t('إنهاء الوصول وفصل الهاتف')}
                        </Button>
                        <Button
                            variant="outline"
                            disabled={busy}
                            className="rounded-xl"
                            onClick={() => setLeaving(null)}
                        >
                            {t('إلغاء')}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
            {visible && (
                <Dialog
                    open
                    onOpenChange={(open) => {
                        if (!open) setHiddenUrl(activation.url);
                    }}
                >
                    <DialogContent
                        dir={direction}
                        lang={locale}
                        aria-describedby="activation-description"
                        className="flex max-h-[90svh] flex-col gap-0 overflow-hidden rounded-3xl bg-white p-0 text-center sm:max-w-md"
                    >
                        <div className="shrink-0 border-b border-slate-100 px-12 py-5 text-start">
                            <DialogTitle
                                id="activation-title"
                                className="text-xl font-bold"
                            >
                                {t('تفعيل الهاتف')} · {activation.name}
                            </DialogTitle>
                        </div>
                        <div className="manager-modal-scroll min-h-0 space-y-5 overflow-y-auto px-6 py-5">
                            {!activation.url.startsWith('https://') ? (
                                <p
                                    role="alert"
                                    className="rounded-xl bg-amber-50 p-4 text-amber-900"
                                >
                                    {t(
                                        'يلزم رابط HTTPS يصل إليه الهاتف. اطلب تشغيل رابط الاختبار من المدير.',
                                    )}
                                </p>
                            ) : (
                                <QRCodeSVG
                                    value={activation.url}
                                    size={240}
                                    marginSize={4}
                                    className="mx-auto max-w-full"
                                />
                            )}
                            <ol className="space-y-3 text-start text-sm text-slate-600">
                                <li>
                                    <EmployeeAppDownload
                                        url={androidDownloadUrl}
                                        compact
                                    />
                                </li>
                                <li>
                                    2.{' '}
                                    {t(
                                        'افتح التطبيق واضغط QR وامسح هذا الرمز.',
                                    )}
                                </li>
                                <li>
                                    3.{' '}
                                    {t(
                                        'يُجهّز ملف الموظف ويفتح حسابه تلقائيًا على هذا الهاتف.',
                                    )}
                                </li>
                            </ol>
                            <DialogDescription
                                id="activation-description"
                                className="text-xs text-slate-500"
                            >
                                {t(
                                    'رمز لمرة واحدة، صالح 30 دقيقة. لا تمسحه بكاميرا المتصفح.',
                                )}
                            </DialogDescription>
                            <Button
                                type="button"
                                className="w-full"
                                onClick={() => setHiddenUrl(activation.url)}
                            >
                                {t('تم')}
                            </Button>
                        </div>
                    </DialogContent>
                </Dialog>
            )}
        </main>
    );
}
