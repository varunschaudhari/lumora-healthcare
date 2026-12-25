import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { selectClass } from '@/components/verification/result-filters';
import { cn } from '@/lib/utils';
import type { Option, PracticeOption } from '@/types/verification';

export type PeriodInfo = {
    kind: 'day' | 'week' | 'month' | 'year' | 'custom';
    label: string;
    start: string;
    end: string;
    previous: { label: string; query: Record<string, string> };
    next: { label: string; query: Record<string, string> } | null;
};

export type ReportFilterState = {
    period: PeriodInfo;
    practice: string | null;
    employee: string | null;
    form: string | null;
};

const KINDS = [
    ['day', 'Day'],
    ['week', 'Week'],
    ['month', 'Month'],
    ['year', 'Year'],
    ['custom', 'Custom'],
] as const;

function periodQuery(period: PeriodInfo): Record<string, string> {
    return period.kind === 'custom'
        ? { period: 'custom', from: period.start, to: period.end }
        : { period: period.kind, date: period.start };
}

/**
 * The one filter row above a dashboard or report: the period (with previous
 * and next), then practice, employee (admins only) and form. Everything
 * below it is counted for exactly this selection.
 */
export function ReportFilters({
    url,
    filters,
    practices,
    employees,
    showPeriod = true,
    extra = {},
}: {
    url: string;
    filters: ReportFilterState;
    practices: PracticeOption[];
    employees: Option[];
    showPeriod?: boolean;
    extra?: Record<string, string>;
}) {
    const [custom, setCustom] = useState(filters.period.kind === 'custom');
    const [from, setFrom] = useState(filters.period.start);
    const [to, setTo] = useState(filters.period.end);

    const visit = (query: Record<string, string | null | undefined>) => {
        const others = {
            practice: filters.practice,
            employee: filters.employee,
            form: filters.form,
            ...extra,
        };
        router.get(
            url,
            Object.fromEntries(
                Object.entries({ ...others, ...query }).filter(
                    ([, value]) =>
                        value !== null && value !== undefined && value !== '',
                ),
            ) as Record<string, string>,
            { preserveScroll: true, preserveState: true },
        );
    };

    const keepPeriod = showPeriod ? periodQuery(filters.period) : {};

    return (
        <div className="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-border bg-card p-4">
            {showPeriod && (
                <div className="grid gap-1.5">
                    <span className="text-sm font-medium" id="period-label">
                        Period
                    </span>
                    <div className="flex flex-wrap items-center gap-2">
                        <div
                            role="group"
                            aria-labelledby="period-label"
                            className="inline-flex rounded-lg border border-input bg-card p-0.5"
                        >
                            {KINDS.map(([kind, label]) => {
                                const active = custom
                                    ? kind === 'custom'
                                    : filters.period.kind === kind;

                                return (
                                    <button
                                        key={kind}
                                        type="button"
                                        aria-pressed={active}
                                        onClick={() => {
                                            if (kind === 'custom') {
                                                setCustom(true);

                                                return;
                                            }
                                            setCustom(false);
                                            visit({ period: kind });
                                        }}
                                        className={cn(
                                            'min-h-10 rounded-md px-3 text-sm font-semibold transition-colors',
                                            active
                                                ? 'bg-primary text-primary-foreground'
                                                : 'hover:bg-secondary',
                                        )}
                                    >
                                        {label}
                                    </button>
                                );
                            })}
                        </div>
                        {!custom && (
                            <div className="inline-flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={`Previous: ${filters.period.previous.label}`}
                                    onClick={() =>
                                        visit(filters.period.previous.query)
                                    }
                                >
                                    <ChevronLeft
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Button>
                                <span
                                    className="min-w-36 px-2 text-center text-sm font-semibold"
                                    aria-live="polite"
                                >
                                    {filters.period.label}
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    disabled={filters.period.next === null}
                                    aria-label={
                                        filters.period.next
                                            ? `Next: ${filters.period.next.label}`
                                            : 'Next period (not started yet)'
                                    }
                                    onClick={() =>
                                        filters.period.next &&
                                        visit(filters.period.next.query)
                                    }
                                >
                                    <ChevronRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </div>
                        )}
                    </div>
                </div>
            )}
            {showPeriod && custom && (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        visit({ period: 'custom', from, to });
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="period-from">From</Label>
                        <Input
                            id="period-from"
                            type="date"
                            value={from}
                            max={to}
                            required
                            onChange={(e) => setFrom(e.target.value)}
                            className="h-11"
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="period-to">To</Label>
                        <Input
                            id="period-to"
                            type="date"
                            value={to}
                            min={from}
                            required
                            onChange={(e) => setTo(e.target.value)}
                            className="h-11"
                        />
                    </div>
                    <Button type="submit" className="h-11">
                        Show
                    </Button>
                </form>
            )}
            <div className="grid min-w-44 gap-1.5">
                <Label htmlFor="report-practice">Practice</Label>
                <select
                    id="report-practice"
                    className={selectClass}
                    value={filters.practice ?? ''}
                    onChange={(e) =>
                        visit({ ...keepPeriod, practice: e.target.value })
                    }
                >
                    <option value="">All practices</option>
                    {practices.map((practice) => (
                        <option key={practice.id} value={practice.id}>
                            {practice.name}
                        </option>
                    ))}
                </select>
            </div>
            {employees.length > 0 && (
                <div className="grid min-w-44 gap-1.5">
                    <Label htmlFor="report-employee">Employee</Label>
                    <select
                        id="report-employee"
                        className={selectClass}
                        value={filters.employee ?? ''}
                        onChange={(e) =>
                            visit({ ...keepPeriod, employee: e.target.value })
                        }
                    >
                        <option value="">Everyone</option>
                        {employees.map((employee) => (
                            <option key={employee.value} value={employee.value}>
                                {employee.label}
                            </option>
                        ))}
                    </select>
                </div>
            )}
            <div className="grid min-w-36 gap-1.5">
                <Label htmlFor="report-form">Form</Label>
                <select
                    id="report-form"
                    className={selectClass}
                    value={filters.form ?? ''}
                    onChange={(e) =>
                        visit({ ...keepPeriod, form: e.target.value })
                    }
                >
                    <option value="">Both forms</option>
                    <option value="short">Short form</option>
                    <option value="full">Full form</option>
                </select>
            </div>
        </div>
    );
}

export { periodQuery };
