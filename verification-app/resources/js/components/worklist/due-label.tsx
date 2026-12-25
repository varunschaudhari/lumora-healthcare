import { AlertTriangle, CalendarClock, Clock } from 'lucide-react';
import { cn } from '@/lib/utils';
import { formatDate } from '@/lib/verification';
import type { DueBucket } from '@/types/worklist';

/** A Y-m-d date's weekday, e.g. "Monday". */
export function weekday(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day)).toLocaleDateString(
        'en-US',
        { weekday: 'long', timeZone: 'UTC' },
    );
}

/**
 * When work is due, in words and with an icon, so urgency never relies on
 * colour alone: "Overdue since Dec 22", "Due today", "Due Monday", "Due Jan 4".
 * A failed verification's retry reads "Retry today" and so on.
 */
export function DueLabel({
    due,
    bucket,
    isRetry = false,
}: {
    due: string | null;
    bucket: DueBucket | null;
    isRetry?: boolean;
}) {
    if (due === null || bucket === null) {
        return <span className="text-muted-foreground">No due date</span>;
    }

    const verb = isRetry ? 'Retry' : 'Due';
    const text = {
        overdue: `Overdue since ${formatDate(due)}`,
        today: `${verb} today`,
        next: `${verb} ${weekday(due)}`,
        later: `${verb} ${formatDate(due)}`,
    }[bucket];
    const Icon =
        bucket === 'overdue'
            ? AlertTriangle
            : bucket === 'today'
              ? Clock
              : CalendarClock;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 font-semibold whitespace-nowrap',
                bucket === 'overdue' && 'text-[#B42318]',
                bucket === 'today' && 'text-[#7A4E0B]',
            )}
        >
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {text}
        </span>
    );
}
