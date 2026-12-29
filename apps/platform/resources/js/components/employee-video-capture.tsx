import { Capacitor, registerPlugin } from '@capacitor/core';
import { useEffect, useRef, useState } from 'react';
import { Video, Square, X } from 'lucide-react';
import { inAndroidApp } from '@/lib/android-device';
import { captureNativeVideo } from '@/lib/native-video';
import type { NativeVideoBridge } from '@/lib/native-video';
import { openMicrophone } from '@/lib/voice-recorder';
import { validateVideoFile, videoTime } from '@/lib/video';
import { CaptureAction } from '@/components/employee-controls';
import { useUiLocale } from '@/hooks/use-ui-locale';

const native = registerPlugin<NativeVideoBridge>('WorkforceVideo');

export default function EmployeeVideoCapture({
    disabled,
    onVideo,
    onBusy,
    onError,
}: {
    disabled: boolean;
    onVideo: (file: File) => void;
    onBusy: (value: boolean) => void;
    onError: (message: string) => void;
}) {
    const { t } = useUiLocale();
    const [open, setOpen] = useState(false);
    const [seconds, setSeconds] = useState(0);
    const [recording, setRecording] = useState(false);
    const preview = useRef<HTMLVideoElement>(null);
    const recorder = useRef<MediaRecorder | null>(null);
    const stream = useRef<MediaStream | null>(null);
    const pending = useRef<AbortController | null>(null);
    const callbacks = useRef({ onVideo, onBusy, onError });
    useEffect(() => {
        callbacks.current = { onVideo, onBusy, onError };
    }, [onVideo, onBusy, onError]);
    useEffect(
        () => () => {
            pending.current?.abort();
            if (recorder.current?.state === 'recording')
                recorder.current.stop();
            stream.current?.getTracks().forEach((track) => track.stop());
        },
        [],
    );
    useEffect(() => {
        if (!recording) return;
        const timer = window.setInterval(
            () => setSeconds((value) => value + 1),
            1000,
        );
        const limit = window.setTimeout(() => {
            if (recorder.current?.state === 'recording')
                recorder.current.stop();
        }, 59000);
        const hidden = () => {
            if (document.hidden) pending.current?.abort();
        };
        document.addEventListener('visibilitychange', hidden);
        return () => {
            clearInterval(timer);
            clearTimeout(limit);
            document.removeEventListener('visibilitychange', hidden);
        };
    }, [recording]);
    const capture = async () => {
        if (disabled || pending.current) return;
        const controller = new AbortController();
        pending.current = controller;
        onBusy(true);
        onError('');
        setSeconds(0);
        try {
            if (inAndroidApp()) {
                if (!Capacitor.isPluginAvailable('WorkforceVideo'))
                    throw new Error(
                        'حدّث تطبيق Android لالتقاط الفيديو مباشرة، أو ارفع فيديو من المعرض. [VIDEO-UPDATE]',
                    );
                const file = await captureNativeVideo(
                    native,
                    crypto.randomUUID(),
                    controller.signal,
                );
                if (!controller.signal.aborted) onVideo(file);
                return;
            }
            if (
                !navigator.mediaDevices?.getUserMedia ||
                typeof MediaRecorder === 'undefined'
            )
                throw new Error(
                    'التسجيل غير متاح في هذا المتصفح. ارفع فيديو من المعرض. [VIDEO-BROWSER]',
                );
            setOpen(true);
            const captureStream = await openMicrophone(
                () =>
                    navigator.mediaDevices.getUserMedia({
                        video: {
                            facingMode: { ideal: 'environment' },
                            width: { ideal: 1280, max: 1920 },
                            height: { ideal: 720, max: 1080 },
                            frameRate: { ideal: 24, max: 30 },
                        },
                        audio: true,
                    }),
                controller.signal,
            );
            if (controller.signal.aborted) {
                captureStream.getTracks().forEach((track) => track.stop());
                return;
            }
            stream.current = captureStream;
            if (preview.current) preview.current.srcObject = captureStream;
            const mime = [
                'video/webm;codecs=vp8,opus',
                'video/webm',
                'video/mp4',
            ].find((value) => MediaRecorder.isTypeSupported(value));
            const current = new MediaRecorder(captureStream, {
                ...(mime ? { mimeType: mime } : {}),
                videoBitsPerSecond: 2_000_000,
                audioBitsPerSecond: 64_000,
            });
            recorder.current = current;
            const chunks: Blob[] = [];
            let bytes = 0;
            await new Promise<void>((resolve, reject) => {
                const abort = () => {
                    if (current.state === 'recording') current.stop();
                };
                controller.signal.addEventListener('abort', abort, {
                    once: true,
                });
                current.ondataavailable = (event) => {
                    if (event.data.size) {
                        chunks.push(event.data);
                        bytes += event.data.size;
                        if (bytes > 50 * 1024 * 1024) controller.abort();
                    }
                };
                current.onerror = () =>
                    reject(
                        new Error(
                            'تعذّر تسجيل الفيديو. تحقق من أذونات الكاميرا والميكروفون. [VIDEO-CAPTURE]',
                        ),
                    );
                current.onstop = () => {
                    controller.signal.removeEventListener('abort', abort);
                    if (!controller.signal.aborted) {
                        try {
                            const type = current.mimeType.includes('mp4')
                                ? 'video/mp4'
                                : 'video/webm';
                            const file = new File(
                                chunks,
                                type === 'video/mp4'
                                    ? 'work-video.mp4'
                                    : 'work-video.webm',
                                { type },
                            );
                            validateVideoFile(file);
                            callbacks.current.onVideo(file);
                        } catch (error) {
                            callbacks.current.onError(
                                error instanceof Error
                                    ? error.message
                                    : 'تعذر قراءة الفيديو. [VIDEO-FILE]',
                            );
                        }
                    }
                    resolve();
                };
                current.start(500);
                setRecording(true);
            });
        } catch (error) {
            if (
                error &&
                typeof error === 'object' &&
                'code' in error &&
                error.code === 'VIDEO-CANCELLED'
            )
                return;
            if (!controller.signal.aborted)
                onError(
                    error instanceof Error && /\[VIDEO-/.test(error.message)
                        ? error.message
                        : 'تعذّر فتح الكاميرا. اسمح بالكاميرا والميكروفون أو ارفع فيديو. [VIDEO-ACCESS]',
                );
        } finally {
            stream.current?.getTracks().forEach((track) => track.stop());
            stream.current = null;
            recorder.current = null;
            if (pending.current === controller) {
                pending.current = null;
                callbacks.current.onBusy(false);
                setRecording(false);
                setOpen(false);
            }
        }
    };
    return (
        <>
            <CaptureAction
                disabled={disabled}
                label={t('تسجيل فيديو')}
                onClick={() => {
                    void capture();
                }}
            >
                <Video size={32} strokeWidth={1.8} />
            </CaptureAction>
            {open && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-label={t('تسجيل فيديو')}
                    className="fixed inset-0 z-50 flex flex-col items-center justify-center gap-5 bg-slate-950 p-4 text-white"
                >
                    <button
                        type="button"
                        aria-label={t('إلغاء الفيديو')}
                        className="absolute end-5 top-5 grid size-12 place-items-center rounded-full bg-white/15"
                        onClick={() => pending.current?.abort()}
                    >
                        <X />
                    </button>
                    <video
                        ref={preview}
                        autoPlay
                        playsInline
                        muted
                        className="max-h-[72svh] w-full max-w-2xl rounded-3xl object-contain"
                    />
                    <span className="font-mono text-xl" dir="ltr">
                        {videoTime(seconds)} / 01:00
                    </span>
                    <button
                        type="button"
                        disabled={!recording}
                        aria-label={t('إيقاف الفيديو')}
                        onClick={() => {
                            if (recorder.current?.state === 'recording')
                                recorder.current.stop();
                        }}
                        className="grid size-20 place-items-center rounded-full bg-orange-500 shadow-lg ring-4 ring-orange-300/30"
                    >
                        <Square size={32} fill="white" />
                    </button>
                </div>
            )}
        </>
    );
}
