import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    AlertTriangle,
    ArrowUpRight,
    Check,
    History,
    LogOut,
    X,
} from 'lucide-react';
import EmployeeProfilePhoto from '@/components/employee-profile-photo';
import EmployeeAttendance from '@/components/employee-attendance';
import type { EmployeeAttendanceState } from '@/components/employee-attendance';
import EmployeeActivity from '@/components/employee-activity';
import type { DayPages } from '@/components/report-day-accordion';
import { EmployeeGuidance } from '@/components/employee-guidance';
import { EmployeeIconButton } from '@/components/employee-controls';
import ReportComposer from '@/components/report-composer';
import { reportProgress } from '@/hooks/use-report-upload';
import { useUiLocale } from '@/hooks/use-ui-locale';
import { processingReport } from '@/lib/report-progress';
import type { ReportProgress } from '@/lib/report-progress';
import { inAndroidApp } from '@/lib/android-device';

export default function EmployeeHome({
    employeeName,
    tenantName,
    reports,
    profilePhotoUrl,
    days,
    aiMode,
    attendance,
}: {
    employeeName: string;
    tenantName: string;
    reports: (ReportProgress & { created_at: string })[];
    profilePhotoUrl: string | null;
    days: DayPages;
    aiMode: string;
    attendance: EmployeeAttendanceState;
}) {
    const { t, locale, direction } = useUiLocale();
    const [settings, setSettings] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const { employeeUploadScope } = usePage<{
        employeeUploadScope: string | null;
    }>().props;
    useEffect(() => {
        if (employeeUploadScope)
            reports
                .filter(processingReport)
                .forEach((report) =>
                    reportProgress.track(employeeUploadScope, report, false),
                );
    }, [reports, employeeUploadScope]);
    const closeSettings = () => {
        setSettings(false);
        setConfirm(false);
    };
    const count = days.data.reduce((sum, day) => sum + day.total, 0);
    return (
        <main
            dir={direction}
            lang={locale}
            className="workforce-surface employee-surface employee-app"
        >
            <Head title={t('حسابي')} />
            <header className="employee-profile">
                <EmployeeProfilePhoto
                    url={profilePhotoUrl}
                    name={employeeName}
                    onOptions={() => {
                        setSettings(true);
                        setConfirm(false);
                    }}
                />
                <div className="employee-profile-name">
                    <h1>
                        <bdi>{employeeName}</bdi>
                    </h1>
                    <p>
                        <bdi>{tenantName}</bdi>
                    </p>
                </div>
                {aiMode !== 'openai' && (
                    <span
                        role="img"
                        aria-label={t(
                            'وضع تجريبي: معالجة الذكاء الاصطناعي محاكاة',
                        )}
                        title={t('معالجة تجريبية')}
                        className="employee-demo"
                    >
                        <AlertTriangle size={18} />
                    </span>
                )}
            </header>
            <div className="employee-content">
                <EmployeeAttendance state={attendance} />
                <ReportComposer
                    settings={{
                        open: settings,
                        onClose: closeSettings,
                        content: (
                            <>
                                {!inAndroidApp() && <EmployeeGuidance />}
                                <EmployeeIconButton
                                    className="employee-danger"
                                    aria-label={t('إلغاء تفعيل هذا الهاتف')}
                                    title={t('إلغاء تفعيل هذا الهاتف')}
                                    onClick={() => setConfirm(!confirm)}
                                >
                                    <LogOut size={20} />
                                </EmployeeIconButton>
                                {confirm && (
                                    <>
                                        <EmployeeIconButton
                                            className="employee-danger"
                                            aria-label={t(
                                                'تأكيد إلغاء تفعيل الهاتف',
                                            )}
                                            onClick={() =>
                                                router.post(
                                                    '/employee/disconnect',
                                                )
                                            }
                                        >
                                            <Check size={20} />
                                        </EmployeeIconButton>
                                        <EmployeeIconButton
                                            aria-label={t('إلغاء')}
                                            onClick={() => setConfirm(false)}
                                        >
                                            <X size={20} />
                                        </EmployeeIconButton>
                                    </>
                                )}
                            </>
                        ),
                    }}
                />
                <section
                    aria-label={t('سجل تقاريري')}
                    className="employee-history"
                >
                    <div className="employee-history-heading">
                        <div
                            className="employee-history-count"
                            aria-label={t('تقارير الأيام المعروضة: {count}', {
                                count,
                            })}
                        >
                            <History size={19} aria-hidden="true" />
                            <span>{count}</span>
                        </div>
                        <Link
                            href="/employee/history"
                            aria-label={t('عرض جميع تقاريري حسب الفترة')}
                            title={t('عرض جميع تقاريري حسب الفترة')}
                            className="employee-tool"
                        >
                            <ArrowUpRight
                                size={21}
                                className="employee-directional"
                            />
                        </Link>
                    </div>
                    <EmployeeActivity days={days} />
                </section>
            </div>
        </main>
    );
}
