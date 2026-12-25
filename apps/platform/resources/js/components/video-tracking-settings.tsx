import { router } from '@inertiajs/react';
import { Hand, Power, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { useUiLocale } from '@/hooks/use-ui-locale';
import type { TrackingFeature } from '@/lib/video-tracking';

export default function VideoTrackingSettings({
    tenant,
    feature,
    canManage,
    platform = false,
}: {
    tenant?: number;
    feature: TrackingFeature;
    canManage: boolean;
    platform?: boolean;
}) {
    const { t } = useUiLocale();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(false);
    if (!canManage) return null;
    const enabled = platform ? feature.available : feature.enabled;
    return (
        <details className="group rounded-2xl border border-orange-100 bg-white/90 px-4 py-3 shadow-sm">
            <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3">
                <span className="flex items-center gap-2 text-sm font-semibold text-slate-700">
                    {platform ? (
                        <ShieldCheck size={19} className="text-orange-500" />
                    ) : (
                        <Hand size={19} className="text-orange-500" />
                    )}
                    {t(
                        platform
                            ? 'التحكم الشامل بتتبّع الفيديو'
                            : 'تتبّع اليدين والقطع بالفيديو',
                    )}
                </span>
                <span
                    className={`rounded-full px-3 py-1 text-xs ${enabled ? 'bg-orange-50 text-orange-700' : 'bg-slate-100 text-slate-500'}`}
                >
                    {t(enabled ? 'مفعّل' : 'متوقف')}
                </span>
            </summary>
            <div className="mt-3 flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-4">
                <div className="max-w-2xl space-y-2 text-sm text-slate-500">
                    <p>
                        {t(
                            platform
                                ? 'إيقاف شامل لكل الشركات. يتوقف العمل الجاري وتبقى التقارير والفيديوهات الأصلية محفوظة.'
                                : 'ميزة اختيارية تبدأ بالضغط على رمز اليدين أو تحديد قطعة داخل فيديو التقرير.',
                        )}
                    </p>
                    <p>
                        {t(
                            'يمكنك إيقافها وإعادة تفعيلها هنا؛ لا حاجة لحذف بيانات أو تغيير التطبيق.',
                        )}
                    </p>
                    {!feature.available && !platform && (
                        <p className="text-amber-700">
                            {t('الميزة متوقفة من إدارة المنصة.')}
                        </p>
                    )}
                    {!feature.ready && (
                        <p className="text-amber-700">
                            {t('عامل التتبّع غير متصل حاليًا.')}
                        </p>
                    )}
                </div>
                <button
                    type="button"
                    role="switch"
                    aria-checked={enabled}
                    disabled={busy}
                    aria-label={t('تفعيل أو إيقاف تتبّع الفيديو')}
                    className={`inline-flex min-h-11 items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold transition disabled:opacity-50 ${enabled ? 'bg-slate-900 text-white' : 'bg-orange-500 text-white shadow-sm hover:bg-orange-600'}`}
                    onClick={() => {
                        setBusy(true);
                        setError(false);
                        router.post(
                            platform
                                ? '/platform/video-tracking'
                                : `/tenants/${tenant}/video-tracking`,
                            { enabled: !enabled },
                            {
                                preserveScroll: true,
                                onError: () => setError(true),
                                onFinish: () => setBusy(false),
                            },
                        );
                    }}
                >
                    <Power size={17} />
                    {t(enabled ? 'إيقاف التتبّع' : 'تفعيل التتبّع')}
                </button>
            </div>
            {error && (
                <p role="alert" className="mt-3 text-sm text-red-700">
                    {t('تعذّر تغيير الإعداد. تحقق من صلاحية الحساب.')}
                </p>
            )}
        </details>
    );
}
