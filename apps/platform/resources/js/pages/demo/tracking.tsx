import { Head } from '@inertiajs/react';
import { Hand, Crosshair, FlaskConical, ShieldCheck } from 'lucide-react';
import { useMemo } from 'react';
import VideoEvidencePlayer from '@/components/video-evidence-player';
import ManagerLanguageSwitch from '@/components/manager-language-switch';
import { useUiLocale } from '@/hooks/use-ui-locale';
import type { TrackingRun } from '@/lib/video-tracking';

type Demo = {
    runs: TrackingRun[];
    sourceUrl: string;
    sourceName: string;
    duration: number;
    seconds: number;
};

export default function TrackingDemo({ demo }: { demo: Demo }) {
    const { locale, direction } = useUiLocale();
    const ar = locale === 'ar';
    const tracking = useMemo(
        () => ({
            base: '/demo/tracking',
            mediaId: 1,
            sourceVersion: 1,
            feature: {
                enabled: true,
                available: true,
                ready: true,
                epoch: 1,
                platform_epoch: 1,
            },
            recorded: demo.runs,
        }),
        [demo.runs],
    );
    return (
        <main
            dir={direction}
            className="min-h-screen bg-[#f5f6fa] px-4 py-7 text-slate-800 sm:px-8"
        >
            <Head title={ar ? 'تجربة تتبّع الفيديو' : 'Video tracking demo'} />
            <div className="mx-auto max-w-5xl space-y-5">
                <header className="flex items-center justify-between gap-4">
                    <span className="text-xl font-bold text-slate-900">
                        Workforce<span className="text-orange-500">.</span>
                    </span>
                    <ManagerLanguageSwitch />
                </header>
                <section className="rounded-[2rem] border-b-4 border-orange-500 bg-gradient-to-br from-slate-900 to-slate-700 p-6 text-white sm:p-8">
                    <div className="mb-3 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1.5 text-xs text-orange-200">
                        <FlaskConical size={15} />
                        {ar
                            ? 'تجربة مستقلة · نتائج تشغيل فعلية'
                            : 'Isolated demo · actual inference results'}
                    </div>
                    <h1 className="text-2xl font-bold sm:text-3xl">
                        {ar
                            ? 'شاهد اليدين والهدف أثناء الحركة'
                            : 'Watch hands and the selected target in motion'}
                    </h1>
                    <p className="mt-3 max-w-3xl text-sm leading-7 text-slate-300">
                        {ar
                            ? 'هذا مشغّل الفيديو نفسه المستخدم في تقاريرك، مع نتائج محفوظة من محرك Python الفعلي. لم نضف تقريرًا لأي موظف ولم نستخدم خدمة AI مدفوعة.'
                            : 'The same video player used in your reports, with recorded results from the actual Python engine. No employee report was added and no paid AI service was used.'}
                    </p>
                </section>
                <p className="rounded-2xl border border-orange-100 bg-orange-50 p-4 text-sm leading-7 text-orange-900">
                    {ar
                        ? 'المقطع التجريبي مركّب: عينة عامة لحركة يد، وبجانبها نسختها المعكوسة لاختبار ظهور يدين، مع هدف صناعي متحرك. المفاصل والمربع ناتجان من التحليل الفعلي؛ المقطع لا يصوّر موظفًا أو قطعة ورشة.'
                        : 'This is a composite test clip: a public hand-motion sample and its mirrored copy to test two visible hands, plus a moving synthetic target. Joints and the box come from actual inference; this is not employee or workshop footage.'}
                </p>
                <VideoEvidencePlayer
                    localSrc="/demo/tracking/video"
                    tracking={tracking}
                />
                <section className="grid gap-3 sm:grid-cols-2">
                    <div className="rounded-2xl border border-white bg-white p-5">
                        <Hand className="mb-2 text-orange-500" size={23} />
                        <h2 className="font-semibold">
                            {ar ? 'اليدان' : 'Hands'}
                        </h2>
                        <p className="mt-2 text-sm leading-7 text-slate-500">
                            {ar
                                ? 'شغّل الفيديو ثم اضغط «اليدان» لإخفاء وإظهار المفاصل. الأخضر عند رصد اليدين معًا ≥80%؛ غياب الرصد لا يثبت غياب اليدين أو جودة العمل.'
                                : 'Play the video and toggle Both hands to show or hide joints. Green means both hands were detected together for ≥80%; missing detection does not prove absence or work quality.'}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-white bg-white p-5">
                        <Crosshair className="mb-2 text-orange-500" size={23} />
                        <h2 className="font-semibold">
                            {ar ? 'الهدف المحدد' : 'Selected target'}
                        </h2>
                        <p className="mt-2 text-sm leading-7 text-slate-500">
                            {ar
                                ? 'المربع البرتقالي يتتبع هدفًا حُدّد قبل التحليل؛ استخدم رمز العين لإخفائه وإظهاره. هذا تتبع بصري، وليس تعرّفًا على اسم قطعة أو تغييرًا للمخزون.'
                                : 'The orange box follows a target selected before analysis; toggle the eye icon to show or hide it. This is visual tracking, not automatic part identification or an inventory update.'}
                        </p>
                    </div>
                </section>
                <footer className="rounded-2xl border border-slate-200 bg-white/60 p-4 text-xs leading-6 text-slate-500">
                    <p className="flex items-center gap-2">
                        <ShieldCheck size={16} />
                        {ar
                            ? 'عرض محلي فقط، منفصل عن بيانات الشركات. إعادة التحليل وتحديد هدف جديد متاحان في تقارير المدير بعد تفعيل الميزة.'
                            : 'Local-only preview, separate from company data. New selections and reanalysis are available in manager reports after enabling the feature.'}
                    </p>
                    <p className="mt-2">
                        {ar ? 'المصدر: ' : 'Source: '}
                        <a
                            href={demo.sourceUrl}
                            target="_blank"
                            rel="noreferrer"
                            className="text-orange-700 underline"
                        >
                            {demo.sourceName}
                        </a>{' '}
                        · {demo.duration.toFixed(1)}s ·{' '}
                        {ar ? 'المعالجة: ' : 'Processing: '}
                        {demo.seconds.toFixed(2)}s
                    </p>
                </footer>
            </div>
        </main>
    );
}
