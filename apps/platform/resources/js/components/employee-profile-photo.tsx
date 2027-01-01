import { router } from '@inertiajs/react';
import {
    Camera,
    CircleUserRound,
    ImagePlus,
    LoaderCircle,
    Settings2,
    Languages,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { useUiLocale } from '@/hooks/use-ui-locale';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export default function EmployeeProfilePhoto({
    url,
    name,
    onOptions,
}: {
    url: string | null;
    name: string;
    onOptions?: () => void;
}) {
    const { t, locale, direction } = useUiLocale();
    const camera = useRef<HTMLInputElement>(null);
    const gallery = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [open, setOpen] = useState(false);
    const [error, setError] = useState('');
    const upload = (file?: File) => {
        if (!file || busy) return;
        if (file.size > 4 * 1024 * 1024) {
            setError(t('الصورة أكبر من 4MB.'));
            return;
        }
        setError('');
        setBusy(true);
        router.post(
            '/employee/profile',
            { photo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => setOpen(false),
                onError: (errors) =>
                    setError(
                        Object.values(errors)[0] ||
                            t('تعذّر حفظ الصورة. أعد المحاولة.'),
                    ),
                onFinish: () => setBusy(false),
            },
        );
    };
    return (
        <section aria-label={t('صورتي الشخصية')} className="employee-avatar">
            <DropdownMenu open={open} onOpenChange={setOpen} dir={direction}>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        aria-label={t('إضافة أو تحديث صورتي الشخصية')}
                        disabled={busy}
                        aria-busy={busy}
                        className="employee-avatar-trigger"
                    >
                        <span className="employee-avatar-photo">
                            {url ? (
                                <img
                                    src={url}
                                    alt={t('صورة {name}', { name })}
                                    className="h-full w-full object-cover"
                                />
                            ) : (
                                <CircleUserRound size={34} strokeWidth={1.5} />
                            )}
                        </span>
                        <span
                            className="employee-avatar-camera"
                            aria-hidden="true"
                        >
                            {busy ? (
                                <LoaderCircle
                                    className="animate-spin"
                                    size={12}
                                />
                            ) : (
                                <Camera size={12} />
                            )}
                        </span>
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="employee-menu">
                    <DropdownMenuItem
                        disabled={busy}
                        onSelect={() => camera.current?.click()}
                    >
                        <Camera />
                        {t('التقاط صورتي بالكاميرا')}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        disabled={busy}
                        onSelect={() => gallery.current?.click()}
                    >
                        <ImagePlus />
                        {t('اختيار صورتي من المعرض')}
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    {onOptions && (
                        <DropdownMenuItem onSelect={onOptions}>
                            <Settings2 />
                            {t('خيارات التسجيل ومساعدة المدير')}
                        </DropdownMenuItem>
                    )}
                    <DropdownMenuItem
                        onSelect={() =>
                            router.post(
                                '/employee/locale',
                                { locale: locale === 'ar' ? 'en' : 'ar' },
                                { preserveScroll: true },
                            )
                        }
                    >
                        <Languages />
                        {locale === 'ar' ? 'English' : 'العربية'}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <input
                ref={camera}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                capture="user"
                className="hidden"
                onChange={(event) => {
                    upload(event.target.files?.[0]);
                    event.target.value = '';
                }}
            />
            <input
                ref={gallery}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="hidden"
                onChange={(event) => {
                    upload(event.target.files?.[0]);
                    event.target.value = '';
                }}
            />
            {error && (
                <p
                    role="alert"
                    className="mt-4 max-w-sm rounded-xl bg-red-100 p-3 text-sm text-red-900"
                >
                    {error}
                </p>
            )}
        </section>
    );
}
