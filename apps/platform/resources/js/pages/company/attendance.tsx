import { Link, router, useForm } from '@inertiajs/react';
import { Clock3, FileChartColumn, Pencil, Settings2 } from 'lucide-react';
import { useState } from 'react';
import CompanyLayout from '@/components/company-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import { useUiLocale } from '@/hooks/use-ui-locale';

type Session = {
    id: number;
    in: string;
    out: string | null;
    late_minutes: number | null;
    seconds: number | null;
};
type Schedule = {
    days: number[];
    starts_at: string;
    ends_at: string;
    grace_minutes: number;
};
type Person = {
    id: number;
    name: string;
    phone: string | null;
    sessions: Session[];
};
export default function Attendance({
    tenantId,
    date,
    schedule,
    employees,
}: {
    tenantId: number;
    date: string;
    schedule: Schedule | null;
    employees: {
        data: Person[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}) {
    const { t, locale } = useUiLocale();
    const [settings, setSettings] = useState(false);
    const [selected, setSelected] = useState<Session | null>(null);
    const form = useForm<Schedule>(
        schedule ?? {
            days: [1, 2, 3, 4, 5],
            starts_at: '09:00',
            ends_at: '18:00',
            grace_minutes: 0,
        },
    );
    const correction = useForm({
        clocked_in_at: '',
        clocked_out_at: '',
        reason: '',
    });
    const time = (value: string) =>
        new Intl.DateTimeFormat(locale, {
            timeZone: 'Asia/Dubai',
            hour: '2-digit',
            minute: '2-digit',
        }).format(new Date(value));
    const local = (value: string) =>
        new Intl.DateTimeFormat('sv-SE', {
            timeZone: 'Asia/Dubai',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .format(new Date(value))
            .replace(' ', 'T');
    const weekdays = [
        'الاثنين',
        'الثلاثاء',
        'الأربعاء',
        'الخميس',
        'الجمعة',
        'السبت',
        'الأحد',
    ];
    return (
        <CompanyLayout tenantId={tenantId} title={t('الحضور والدوام')}>
            <div className="company-actions">
                <label>
                    {t('التاريخ')}
                    <Input
                        type="date"
                        value={date}
                        onChange={(e) =>
                            router.get(
                                `/tenants/${tenantId}/attendance`,
                                { date: e.target.value },
                                { preserveScroll: true },
                            )
                        }
                    />
                </label>
                <Button variant="outline" onClick={() => setSettings(true)}>
                    <Settings2 size={17} />
                    {t('إعدادات الدوام')}
                </Button>
            </div>
            <p className="company-caption">
                {t(
                    'الأوقات بتوقيت دبي. الساعات هي مدة الحضور المسجلة، ولا تثبت ساعات العمل الفعلية أو الإنجاز.',
                )}
            </p>
            {!schedule && (
                <p className="company-notice">
                    {t(
                        'اضبط أيام الدوام ووقت البداية لحساب التأخير. لا تُطبّق التغييرات على التسجيلات السابقة.',
                    )}
                </p>
            )}
            <section
                className="company-panel company-attendance-list"
                aria-label={t('حضور الموظفين')}
            >
                {employees.data.map((person) => (
                    <article className="company-person" key={person.id}>
                        <div className="company-person-heading">
                            <div>
                                <h2>
                                    <bdi>{person.name}</bdi>
                                </h2>
                                <span dir="ltr">{person.phone}</span>
                            </div>
                            <Link
                                className="company-link"
                                href={`/tenants/${tenantId}/employees/${person.id}/summaries`}
                            >
                                <FileChartColumn size={17} />
                                {t('ملخصات الموظف')}
                            </Link>
                        </div>
                        {person.sessions.length === 0 ? (
                            <p className="company-caption">
                                {t('لا يوجد تسجيل دخول لهذا اليوم')}
                            </p>
                        ) : (
                            person.sessions.map((session) => (
                                <div
                                    className="company-session"
                                    key={session.id}
                                >
                                    <span>
                                        <Clock3 size={16} />
                                        <bdi>
                                            {time(session.in)} —{' '}
                                            {session.out
                                                ? time(session.out)
                                                : t('الخروج غير مسجل')}
                                        </bdi>
                                    </span>
                                    <span>
                                        {t('التأخير')}:{' '}
                                        {session.late_minutes === null
                                            ? '—'
                                            : `${session.late_minutes} ${t('دقيقة')}`}
                                    </span>
                                    <span>
                                        {t('مدة الحضور')}:{' '}
                                        {session.seconds === null
                                            ? '—'
                                            : `${(session.seconds / 3600).toFixed(2)} ${t('ساعة')}`}
                                    </span>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            setSelected(session);
                                            correction.setData({
                                                clocked_in_at: local(
                                                    session.in,
                                                ),
                                                clocked_out_at: session.out
                                                    ? local(session.out)
                                                    : '',
                                                reason: '',
                                            });
                                            correction.clearErrors();
                                        }}
                                    >
                                        <Pencil size={15} />
                                        {t('تصحيح')}
                                    </Button>
                                </div>
                            ))
                        )}
                    </article>
                ))}
                {employees.data.length === 0 && (
                    <p className="company-empty">{t('لا يوجد موظفون')}</p>
                )}
            </section>
            <nav className="company-actions">
                {employees.prev_page_url && (
                    <Link href={employees.prev_page_url}>{t('السابق')}</Link>
                )}
                {employees.next_page_url && (
                    <Link href={employees.next_page_url}>{t('التالي')}</Link>
                )}
            </nav>
            <Dialog open={settings} onOpenChange={setSettings}>
                <DialogContent className="company-dialog">
                    <DialogTitle>{t('إعدادات الدوام')}</DialogTitle>
                    <DialogDescription>
                        {t(
                            'توقيت دبي. يمكنك تسجيل فترات دخول وخروج متعددة؛ الفترات المفتوحة لا تُحسب كساعات مكتملة.',
                        )}
                    </DialogDescription>
                    <form
                        className="company-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(
                                `/tenants/${tenantId}/attendance/schedule`,
                                { onSuccess: () => setSettings(false) },
                            );
                        }}
                    >
                        <fieldset>
                            <legend>{t('أيام العمل')}</legend>
                            <div className="company-days">
                                {weekdays.map((day, i) => (
                                    <label key={day}>
                                        <input
                                            type="checkbox"
                                            checked={form.data.days.includes(
                                                i + 1,
                                            )}
                                            onChange={(e) =>
                                                form.setData(
                                                    'days',
                                                    e.target.checked
                                                        ? [
                                                              ...form.data.days,
                                                              i + 1,
                                                          ]
                                                        : form.data.days.filter(
                                                              (d) =>
                                                                  d !== i + 1,
                                                          ),
                                                )
                                            }
                                        />
                                        {t(day)}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <div className="company-field-pair">
                            <label>
                                {t('بداية الدوام')}
                                <Input
                                    type="time"
                                    required
                                    value={form.data.starts_at}
                                    onChange={(e) =>
                                        form.setData(
                                            'starts_at',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label>
                                {t('نهاية الدوام')}
                                <Input
                                    type="time"
                                    required
                                    value={form.data.ends_at}
                                    onChange={(e) =>
                                        form.setData('ends_at', e.target.value)
                                    }
                                />
                            </label>
                        </div>
                        <label>
                            {t('فترة السماح بالدقائق')}
                            <Input
                                type="number"
                                min={0}
                                max={120}
                                required
                                value={form.data.grace_minutes}
                                onChange={(e) =>
                                    form.setData(
                                        'grace_minutes',
                                        Number(e.target.value),
                                    )
                                }
                            />
                        </label>
                        {Object.values(form.errors).map((error) => (
                            <p role="alert" key={error}>
                                {t(error)}
                            </p>
                        ))}
                        <Button type="submit" disabled={form.processing}>
                            {t('حفظ الإعدادات')}
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
            <Dialog
                open={selected !== null}
                onOpenChange={(open) => {
                    if (!open) setSelected(null);
                }}
            >
                <DialogContent className="company-dialog">
                    <DialogTitle>{t('تصحيح تسجيل الحضور')}</DialogTitle>
                    <DialogDescription>
                        {t(
                            'يُحفظ سبب التصحيح والقيم السابقة في سجل تدقيق. أدخل الأوقات بتوقيت دبي.',
                        )}
                    </DialogDescription>
                    <form
                        className="company-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (selected)
                                correction.post(
                                    `/tenants/${tenantId}/attendance/${selected.id}/correct`,
                                    { onSuccess: () => setSelected(null) },
                                );
                        }}
                    >
                        <label>
                            {t('وقت الدخول')}
                            <Input
                                type="datetime-local"
                                required
                                value={correction.data.clocked_in_at}
                                onChange={(e) =>
                                    correction.setData(
                                        'clocked_in_at',
                                        e.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            {t('وقت الخروج')}
                            <Input
                                type="datetime-local"
                                required
                                value={correction.data.clocked_out_at}
                                onChange={(e) =>
                                    correction.setData(
                                        'clocked_out_at',
                                        e.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            {t('سبب التصحيح')}
                            <Input
                                required
                                minLength={10}
                                maxLength={500}
                                value={correction.data.reason}
                                onChange={(e) =>
                                    correction.setData('reason', e.target.value)
                                }
                            />
                        </label>
                        {Object.values(correction.errors).map((error) => (
                            <p role="alert" key={error}>
                                {t(error)}
                            </p>
                        ))}
                        <Button type="submit" disabled={correction.processing}>
                            {t('حفظ التصحيح')}
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </CompanyLayout>
    );
}
