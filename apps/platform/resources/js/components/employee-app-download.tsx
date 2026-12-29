import { useRef, useState } from 'react';
import {
    ArrowUpRight,
    Check,
    Copy,
    Download,
    QrCode,
    Share2,
    Smartphone,
} from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import { useUiLocale } from '@/hooks/use-ui-locale';
import {
    publicAppDownloadUrl,
    copyAppDownload,
    shareAppDownload,
} from '@/lib/app-download';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

export function AppDownloadPanel({ url: configured }: { url: string }) {
    const { t } = useUiLocale();
    const url = publicAppDownloadUrl(configured, window.location.origin);
    const input = useRef<HTMLInputElement>(null);
    const [status, setStatus] = useState('');
    const [copied, setCopied] = useState(false);
    const [busy, setBusy] = useState(false);
    const finish = (result: 'copied' | 'shared' | 'cancelled' | 'manual') => {
        setCopied(result === 'copied');
        setStatus(
            result === 'copied'
                ? t('تم نسخ رابط التنزيل')
                : result === 'manual'
                  ? t('حدّد الرابط وانسخه يدويًا.')
                  : '',
        );
        if (result === 'manual') {
            input.current?.focus();
            input.current?.select();
        }
    };
    const act = async (share: boolean) => {
        if (!url || busy) return;
        setBusy(true);
        try {
            const write = navigator.clipboard?.writeText.bind(
                navigator.clipboard,
            );
            finish(
                await (share
                    ? shareAppDownload(
                          url,
                          t('تطبيق الموظف'),
                          navigator.share?.bind(navigator),
                          write,
                      )
                    : copyAppDownload(url, write)),
            );
        } finally {
            setBusy(false);
        }
    };
    if (!url)
        return (
            <p role="alert">
                {t('رابط تنزيل التطبيق غير متاح. اطلب مساعدة المدير.')}
            </p>
        );
    return (
        <div className="app-download-panel">
            <div className="app-download-qr">
                <QRCodeSVG
                    value={url}
                    size={208}
                    marginSize={4}
                    fgColor="#172b46"
                    title={t('رمز تنزيل تطبيق الموظف')}
                />
                <span>
                    <Smartphone size={16} aria-hidden="true" /> Android
                </span>
            </div>
            <p className="app-download-instruction">
                {t('امسح بكاميرا الهاتف لتنزيل التطبيق.')}
            </p>
            <div className="app-download-link">
                <input
                    ref={input}
                    aria-label={t('رابط تنزيل التطبيق')}
                    dir="ltr"
                    value={url}
                    readOnly
                    onFocus={(event) => event.currentTarget.select()}
                />
                <button
                    type="button"
                    aria-label={t('نسخ رابط التنزيل')}
                    title={t('نسخ رابط التنزيل')}
                    disabled={busy}
                    onClick={() => {
                        void act(false);
                    }}
                >
                    {copied ? <Check size={19} /> : <Copy size={19} />}
                </button>
            </div>
            <div className="app-download-actions">
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => {
                        void act(true);
                    }}
                >
                    <Share2 size={18} />
                    {t('مشاركة الرابط')}
                </button>
                <a href={url} target="_blank" rel="noreferrer">
                    <Download size={18} />
                    {t('فتح التنزيل')}
                    <ArrowUpRight size={16} />
                </a>
            </div>
            <p role="status" aria-live="polite" className="app-download-status">
                {status}
            </p>
            <div className="app-download-next">
                <span aria-hidden="true">02</span>
                <p>
                    {t(
                        'بعد التثبيت، افتح التطبيق وامسح رمز تفعيل الموظف من لوحة المدير.',
                    )}
                </p>
            </div>
        </div>
    );
}

export default function EmployeeAppDownload({
    url,
    compact = false,
}: {
    url: string;
    compact?: boolean;
}) {
    const { t, locale, direction } = useUiLocale();
    return (
        <Dialog>
            <DialogTrigger asChild>
                <button
                    type="button"
                    className={
                        compact ? 'app-download-inline' : 'app-download-trigger'
                    }
                >
                    {compact ? <QrCode size={18} /> : <Smartphone size={18} />}
                    {t(
                        compact
                            ? 'رابط وQR لتنزيل التطبيق'
                            : 'تنزيل تطبيق Android',
                    )}
                </button>
            </DialogTrigger>
            <DialogContent
                dir={direction}
                lang={locale}
                className="app-download-dialog"
            >
                <div className="app-download-heading">
                    <span aria-hidden="true">01</span>
                    <div>
                        <DialogTitle>{t('تنزيل تطبيق الموظف')}</DialogTitle>
                        <DialogDescription>
                            {t('رابط عام للتنزيل، ورمز منفصل لربط الهاتف.')}
                        </DialogDescription>
                    </div>
                </div>
                <AppDownloadPanel url={url} />
            </DialogContent>
        </Dialog>
    );
}
