import { Head, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
 * Report settings: which days count as working days for the "per working
 * day" productivity figure.
 */
export default function ReportSettings({
    workingDays,
    timezone,
}: {
    workingDays: number[];
    timezone: string;
}) {
    const form = useForm<{ working_days: number[] }>({
        working_days: workingDays,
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
            <Head title="Report settings" />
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
                        in the productivity report. Days and months in every
                        report follow{' '}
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
                <Button
                    type="submit"
                    disabled={form.processing || !form.isDirty}
                >
                    Save working days
                </Button>
            </form>
        </>
    );
}

ReportSettings.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
