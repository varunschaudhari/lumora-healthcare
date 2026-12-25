import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarPlus, FilePlus2, RotateCcw } from 'lucide-react';
import { Fragment } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { VerificationStatusBadge } from '@/components/verification/verification-badges';
import { Pagination } from '@/components/verification/verification-results';
import { AssigneeControl } from '@/components/worklist/assignee-control';
import { DueLabel, weekday } from '@/components/worklist/due-label';
import { cn } from '@/lib/utils';
import { formatDate } from '@/lib/verification';
import { worklist } from '@/routes';
import { index as schedulesIndex } from '@/routes/schedules';
import { create, edit, show } from '@/routes/verifications';
import type { Paginated } from '@/types/verification';
import type {
    DueBucket,
    StaffOption,
    WorklistRow,
    WorklistSummary,
} from '@/types/worklist';

type Tab = 'mine' | 'unassigned' | 'everyone' | 'waiting';

type Props = {
    records: Paginated<WorklistRow>;
    tab: Tab;
    tabs: Tab[];
    filters: { practice: string | null; employee: string | null };
    summary: WorklistSummary;
    today: string;
    practices: { id: string; name: string; code: string }[];
    staff: StaffOption[];
};

const ALL = 'all';

const linkClass =
    'font-semibold text-[#14625F] underline-offset-2 hover:underline';

/**
 * What to do next, most urgent first: open work (drafts, pending, and failed
 * verifications due for a retry) grouped by when it's due, and the failed
 * ones waiting for the practice's corrected details.
 */
export default function Worklist({
    records,
    tab,
    tabs,
    filters,
    summary,
    practices,
    staff,
}: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const nextDay = weekday(summary.nextDay);

    const visit = (changes: Partial<Props['filters']> & { tab?: Tab }) => {
        const next = { tab, ...filters, ...changes };
        router.get(
            worklist().url,
            Object.fromEntries(
                Object.entries(next).filter(
                    ([key, value]) =>
                        value !== null &&
                        value !== '' &&
                        !(key === 'tab' && value === 'mine'),
                ),
            ),
            { preserveScroll: true, preserveState: true },
        );
    };

    const tabLabels: Record<Tab, string> = {
        mine: `Mine (${summary.mine})`,
        unassigned: `Unassigned (${summary.unassigned})`,
        everyone: 'Everyone',
        waiting: `Waiting for practice (${summary.waiting})`,
    };

    const bucketTitles: Record<DueBucket, string> = {
        overdue: 'Overdue',
        today: 'Due today',
        next: `Due ${nextDay}`,
        later: 'Later',
    };

    return (
        <>
            <Head title="Worklist" />
            <PageHeader
                title="Worklist"
                description="What to do next, most urgent first. A verification is due a set number of working days before its date of service (Settings)."
                actions={
                    <>
                        <Button asChild variant="outline">
                            <Link href={schedulesIndex()}>
                                <CalendarPlus
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Import a schedule
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={create()}>
                                <FilePlus2
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                New verification
                            </Link>
                        </Button>
                    </>
                }
            />

            <dl className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Tile
                    label="My overdue"
                    value={summary.overdue}
                    tone={summary.overdue > 0 ? 'alert' : undefined}
                />
                <Tile
                    label="Mine due today"
                    value={summary.today}
                    tone={summary.today > 0 ? 'warn' : undefined}
                />
                <Tile label={`Mine due ${nextDay}`} value={summary.next} />
                <Tile label="Unassigned" value={summary.unassigned} />
            </dl>

            {errors.assignee && (
                <p
                    role="alert"
                    className="mb-4 rounded-xl border border-[#F0C36D] bg-[#FFF8EA] px-4 py-3 text-sm text-[#5C3A06]"
                >
                    {errors.assignee}
                </p>
            )}

            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <nav
                    aria-label="Worklist tabs"
                    className="flex flex-wrap gap-2"
                >
                    {tabs.map((value) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={tab === value}
                            onClick={() =>
                                visit({
                                    tab: value,
                                    employee:
                                        value === 'everyone'
                                            ? filters.employee
                                            : null,
                                })
                            }
                            className={cn(
                                'inline-flex min-h-10 items-center rounded-lg border px-4 text-sm font-semibold transition-colors',
                                tab === value
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-input bg-card hover:bg-secondary',
                            )}
                        >
                            {tabLabels[value]}
                        </button>
                    ))}
                </nav>
                <div className="flex flex-wrap gap-3">
                    {practices.length > 1 && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="worklist-practice">Practice</Label>
                            <Select
                                value={filters.practice ?? ALL}
                                onValueChange={(value) =>
                                    visit({
                                        practice: value === ALL ? null : value,
                                    })
                                }
                            >
                                <SelectTrigger
                                    id="worklist-practice"
                                    className="h-10 w-56"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>
                                        All practices
                                    </SelectItem>
                                    {practices.map((practice) => (
                                        <SelectItem
                                            key={practice.id}
                                            value={practice.id}
                                        >
                                            {practice.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                    {tab === 'everyone' && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="worklist-employee">
                                Assigned to
                            </Label>
                            <Select
                                value={filters.employee ?? ALL}
                                onValueChange={(value) =>
                                    visit({
                                        employee: value === ALL ? null : value,
                                    })
                                }
                            >
                                <SelectTrigger
                                    id="worklist-employee"
                                    className="h-10 w-56"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>Anyone</SelectItem>
                                    {staff.map((person) => (
                                        <SelectItem
                                            key={person.id}
                                            value={person.id}
                                        >
                                            {person.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                </div>
            </div>

            {tab === 'waiting' && (
                <p className="mb-4 text-sm text-muted-foreground">
                    Failed verifications from the last 30 days without a retry
                    date. Once the practice sends corrected details, use Retry,
                    or give it a retry date with Edit.
                </p>
            )}

            <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                <table className="w-full min-w-[980px] border-separate border-spacing-0 text-sm">
                    <thead>
                        <tr className="bg-[#F8FAF9] text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            {[
                                tab === 'waiting' ? 'Failed' : 'Due',
                                'Record',
                                'Patient',
                                'Practice and insurance',
                                'Status',
                                'Assigned to',
                            ].map((heading) => (
                                <th
                                    key={heading}
                                    scope="col"
                                    className="border-b border-border px-4 py-3"
                                >
                                    {heading}
                                </th>
                            ))}
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {records.data.length === 0 && (
                            <tr>
                                <td
                                    colSpan={7}
                                    className="px-4 py-10 text-center text-muted-foreground"
                                >
                                    {
                                        {
                                            mine: 'Nothing assigned to you right now. Claim something from Unassigned.',
                                            unassigned:
                                                'No unassigned work. Everything has someone on it.',
                                            everyone: 'No open work.',
                                            waiting:
                                                'No failed verifications are waiting for a practice.',
                                        }[tab]
                                    }
                                </td>
                            </tr>
                        )}
                        {records.data.map((row, i) => {
                            const startsGroup =
                                tab !== 'waiting' &&
                                row.bucket !== null &&
                                row.bucket !== records.data[i - 1]?.bucket;

                            return (
                                <Fragment key={row.id}>
                                    {startsGroup && row.bucket && (
                                        <tr>
                                            <th
                                                colSpan={7}
                                                scope="colgroup"
                                                className="border-b border-border bg-secondary/50 px-4 py-2 text-left text-xs font-bold tracking-wide uppercase"
                                            >
                                                {bucketTitles[row.bucket]}
                                            </th>
                                        </tr>
                                    )}
                                    <WorkRow
                                        row={row}
                                        staff={staff}
                                        waiting={tab === 'waiting'}
                                    />
                                </Fragment>
                            );
                        })}
                    </tbody>
                </table>
            </div>

            <Pagination records={records} countLabel="items" />
        </>
    );
}

function WorkRow({
    row,
    staff,
    waiting,
}: {
    row: WorklistRow;
    staff: StaffOption[];
    waiting: boolean;
}) {
    const isFailed = row.status === 'failed';

    return (
        <tr className="align-top">
            <td className="border-b border-border px-4 py-3">
                {waiting ? (
                    <span className="font-semibold">{row.failureReason}</span>
                ) : (
                    <DueLabel
                        due={row.due}
                        bucket={row.bucket}
                        isRetry={isFailed}
                    />
                )}
                {row.dateOfService && (
                    <div className="mt-1 text-xs whitespace-nowrap text-muted-foreground">
                        Service {formatDate(row.dateOfService)}
                    </div>
                )}
            </td>
            <td className="border-b border-border px-4 py-3">
                <Link
                    href={show(row.id)}
                    className={cn(linkClass, 'whitespace-nowrap')}
                >
                    {row.recordNumber}
                </Link>
                {row.attempt > 1 && (
                    <div className="mt-1 text-xs text-muted-foreground">
                        Attempt {row.attempt}
                    </div>
                )}
            </td>
            <td className="border-b border-border px-4 py-3">
                <span className="font-semibold">{row.patient.name}</span>
                <div className="text-xs whitespace-nowrap text-muted-foreground">
                    {row.patient.dob
                        ? `Born ${formatDate(row.patient.dob)}`
                        : 'Birth date not recorded'}
                </div>
            </td>
            <td className="border-b border-border px-4 py-3">
                {row.practice}
                <div className="text-xs text-muted-foreground">
                    {row.insuranceCompany ?? 'Insurance not chosen'}
                </div>
            </td>
            <td className="border-b border-border px-4 py-3">
                <VerificationStatusBadge status={row.status} />
                {isFailed && !waiting && row.failureReason && (
                    <div className="mt-1 text-xs text-muted-foreground">
                        {row.failureReason}
                    </div>
                )}
            </td>
            <td className="border-b border-border px-4 py-3">
                <AssigneeControl
                    recordId={row.id}
                    recordNumber={row.recordNumber}
                    practiceId={row.practiceId}
                    assignee={row.assignee}
                    can={row.can}
                    staff={staff}
                />
            </td>
            <td className="border-b border-border px-4 py-3 whitespace-nowrap">
                {isFailed ? (
                    <Button asChild size="sm">
                        <Link href={create({ query: { from: row.id } })}>
                            <RotateCcw className="size-4" aria-hidden="true" />
                            Retry
                            <span className="sr-only"> {row.recordNumber}</span>
                        </Link>
                    </Button>
                ) : (
                    <Button asChild size="sm">
                        <Link href={edit(row.id)}>
                            {row.status === 'draft' ? 'Continue' : 'Open'}
                            <span className="sr-only"> {row.recordNumber}</span>
                        </Link>
                    </Button>
                )}
            </td>
        </tr>
    );
}

function Tile({
    label,
    value,
    tone,
}: {
    label: string;
    value: number;
    tone?: 'alert' | 'warn';
}) {
    return (
        <div
            className={cn(
                'rounded-2xl border border-border bg-card p-4',
                tone === 'alert' && 'border-[#F3B8B2] bg-[#FEF3F2]',
                tone === 'warn' && 'border-[#F0C36D] bg-[#FFF8EA]',
            )}
        >
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-3xl font-bold tabular-nums">{value}</dd>
        </div>
    );
}
