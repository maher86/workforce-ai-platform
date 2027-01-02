import { useForm } from '@inertiajs/react';
import { Clock3, LogIn, LogOut, AlertCircle } from 'lucide-react';
import { useUiLocale } from '@/hooks/use-ui-locale';

export type EmployeeAttendanceState = {
    open: { key: string; at: string } | null;
    scheduled: boolean;
};
export default function EmployeeAttendance({
    state,
}: {
    state: EmployeeAttendanceState;
}) {
    const { t, locale } = useUiLocale();
    const form = useForm({
        action: state.open ? 'out' : 'in',
        key: state.open?.key ?? crypto.randomUUID(),
    });
    const label = t(
        state.open ? 'تسجيل الخروج من الدوام' : 'تسجيل الدخول للدوام',
    );
    const submit = () => {
        form.transform(() => ({
            action: state.open ? 'out' : 'in',
            key: state.open?.key ?? form.data.key,
        }));
        form.post('/employee/attendance', {
            preserveScroll: true,
            onSuccess: () => form.setData('key', crypto.randomUUID()),
        });
    };
    return (
        <div className="employee-attendance">
            <Clock3 size={18} aria-hidden="true" />
            <span>
                {state.open
                    ? new Intl.DateTimeFormat(locale, {
                          timeZone: 'Asia/Dubai',
                          hour: '2-digit',
                          minute: '2-digit',
                      }).format(new Date(state.open.at))
                    : '—'}
            </span>
            <button
                type="button"
                aria-label={label}
                title={label}
                disabled={form.processing}
                onClick={submit}
            >
                {state.open ? <LogOut size={21} /> : <LogIn size={21} />}
            </button>
            {Object.values(form.errors).length > 0 && (
                <span
                    role="img"
                    aria-label={Object.values(form.errors)
                        .map((error) => t(error))
                        .join(' ')}
                    title={Object.values(form.errors)
                        .map((error) => t(error))
                        .join(' ')}
                >
                    <AlertCircle size={18} />
                </span>
            )}
        </div>
    );
}
