import { ArrowDown, ArrowUp, Minus } from 'lucide-react';
import type { ReactNode } from 'react';

/**
 * A headline figure: label, value, and the change from the previous
 * period. Whether up is good decides the change's colour; an arrow and the
 * words carry the meaning too, so colour is never the only cue.
 */
export function StatTile({
    label,
    value,
    change,
    changeUnit = '%',
    upIsGood = true,
    previousLabel,
    detail,
}: {
    label: string;
    value: string;
    /** Percentage change, or percentage points with changeUnit "pts". Null: no comparison. */
    change: number | null;
    changeUnit?: '%' | 'pts';
    upIsGood?: boolean | null;
    previousLabel: string;
    detail?: ReactNode;
}) {
    const direction =
        change === null || change === 0 ? 'flat' : change > 0 ? 'up' : 'down';
    const good =
        upIsGood === null || direction === 'flat'
            ? null
            : (direction === 'up') === upIsGood;
    const Icon =
        direction === 'up' ? ArrowUp : direction === 'down' ? ArrowDown : Minus;

    return (
        <div className="rounded-2xl border border-border bg-card p-4">
            <p className="text-sm font-semibold text-muted-foreground">
                {label}
            </p>
            <p className="mt-1 text-3xl font-extrabold tracking-tight">
                {value}
            </p>
            {detail && (
                <p className="mt-0.5 text-sm text-muted-foreground">{detail}</p>
            )}
            <p
                className="mt-2 flex items-center gap-1 text-xs"
                style={{
                    color:
                        good === null
                            ? 'var(--chart-ink-2)'
                            : good
                              ? 'var(--delta-good)'
                              : 'var(--delta-bad)',
                }}
            >
                <Icon className="size-3.5 shrink-0" aria-hidden="true" />
                <span>
                    {change === null
                        ? `No comparison with ${previousLabel}`
                        : direction === 'flat'
                          ? `Same as ${previousLabel}`
                          : `${direction === 'up' ? 'Up' : 'Down'} ${Math.abs(change).toFixed(1)}${changeUnit === 'pts' ? ' points' : '%'} on ${previousLabel}`}
                </span>
            </p>
        </div>
    );
}
