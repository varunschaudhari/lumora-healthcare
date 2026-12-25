import { Head, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as settingsIndex } from '@/routes/settings';
import { update } from '@/routes/settings/reports';

const DAYS = [
    [1, 'Monday'],
    [2, 'Tuesday'],
    [3, 'Wednesday'],
    [4, 'Thursday'],
    [5, 'Friday'],
    [6, 'Saturday'],
    [7, 'Sunday'],
] as const;

/**
 * Which days count as working days (for the "per working day" productivity
 * figure and for due dates), and how many working days before its date of
 * service a verification is due.
 */
export default function ReportSettings({
    workingDays,
    dueLeadDays,
    maxDueLeadDays,
    timezone,
}: {
    workingDays: number[];
    dueLeadDays: number;
    maxDueLeadDays: number;
    timezone: string;
}) {
    const form = useForm<{ working_days: number[]; due_lead_days: number }>({
        working_days: workingDays,
        due_lead_days: dueLeadDays,
    });

    const toggle = (day: number, checked: boolean) =>
        form.setData(
            'working_days',
            checked
                ? [...form.data.working_days, day].sort((a, b) => a - b)
                : form.data.working_days.filter((d) => d !== day),
        );

    return (
        <>
            <Head title="Working days and due dates" />
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(update(), { preserveScroll: true });
                }}
                className="max-w-xl space-y-5 rounded-2xl border border-border bg-card p-5 md:p-6"
            >
                <fieldset>
                    <legend className="text-lg font-bold">Working days</legend>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Used for each employee&rsquo;s average per working day
                        in the productivity report, and for due dates on the
                        worklist. Days and months in every report follow{' '}
                        {timezone === 'America/Chicago'
                            ? 'US Central time'
                            : timezone}
                        .
                    </p>
                    <div className="mt-4 grid gap-3 sm:grid-cols-2">
                        {DAYS.map(([day, name]) => (
                            <div key={day} className="flex items-center gap-3">
                                <Checkbox
                                    id={`day-${day}`}
                                    checked={form.data.working_days.includes(
                                        day,
                                    )}
                                    onCheckedChange={(checked) =>
                                        toggle(day, checked === true)
                                    }
                                />
                                <Label
                                    htmlFor={`day-${day}`}
                                    className="text-[15px] font-normal"
                                >
                                    {name}
                                </Label>
                            </div>
                        ))}
                    </div>
                    <InputError
                        className="mt-2"
                        message={form.errors.working_days}
                    />
                </fieldset>
                <fieldset className="border-t border-border pt-5">
                    <legend className="text-lg font-bold">Due dates</legend>
                    <p className="mt-1 text-sm text-muted-foreground">
                        A verification is due this many working days before its
                        date of service. Without a date of service, it is due
                        the next working day after it was created. Changing
                        this, or the working days, updates open verifications.
                    </p>
                    <div className="mt-4 flex items-center gap-3">
                        <Input
                            id="due-lead-days"
                            type="number"
                            inputMode="numeric"
                            min={0}
                            max={maxDueLeadDays}
                            value={form.data.due_lead_days}
                            onChange={(e) =>
                                form.setData(
                                    'due_lead_days',
                                    Number(e.target.value),
                                )
                            }
                            aria-invalid={
                                form.errors.due_lead_days ? true : undefined
                            }
                            className="h-11 w-24 tabular-nums"
                        />
                        <Label
                            htmlFor="due-lead-days"
                            className="text-[15px] font-normal"
                        >
                            working days before the date of service
                        </Label>
                    </div>
                    <InputError
                        className="mt-2"
                        message={form.errors.due_lead_days}
                    />
                </fieldset>
                <Button
                    type="submit"
                    disabled={form.processing || !form.isDirty}
                >
                    Save settings
                </Button>
            </form>
        </>
    );
}

ReportSettings.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
