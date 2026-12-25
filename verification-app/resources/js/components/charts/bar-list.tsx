import { useState } from 'react';
import { formatCount } from '@/components/charts/scale';

export type BarItem = {
    value: string;
    label: string;
    count: number;
    share: number;
};

/**
 * Parts of a whole as ranked horizontal bars, largest first, all in one
 * colour: a name, a bar and its count at the tip. Hover or focus shows the
 * share; the chart's table view lists every share too.
 */
export function BarList({
    items,
    color = 'var(--chart-1)',
    shareOf,
    href,
}: {
    items: BarItem[];
    color?: string;
    /** What the share is of, e.g. "of failed". */
    shareOf: string;
    /** A link for each item, e.g. to the records behind it. */
    href?: (item: BarItem) => string;
}) {
    const [active, setActive] = useState<string | null>(null);
    const max = Math.max(1, ...items.map((item) => item.count));

    return (
        <ul className="space-y-3">
            {items.map((item) => {
                const label = href ? (
                    <a
                        href={href(item)}
                        className="underline-offset-2 hover:underline"
                    >
                        {item.label}
                    </a>
                ) : (
                    item.label
                );

                return (
                    <li
                        key={item.value}
                        tabIndex={href ? undefined : 0}
                        onPointerEnter={() => setActive(item.value)}
                        onPointerLeave={() => setActive(null)}
                        onFocus={() => setActive(item.value)}
                        onBlur={() => setActive(null)}
                        className="relative rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        <div className="mb-1 text-sm">{label}</div>
                        <div className="flex items-center gap-2">
                            <div className="h-3 flex-1">
                                <div
                                    className="h-3 rounded-r"
                                    style={{
                                        width: `${(item.count / max) * 100}%`,
                                        minWidth: item.count > 0 ? 3 : 0,
                                        background: color,
                                        opacity:
                                            active === null ||
                                            active === item.value
                                                ? 1
                                                : 0.55,
                                    }}
                                />
                            </div>
                            <span className="w-10 text-right text-sm font-semibold tabular-nums">
                                {formatCount(item.count)}
                            </span>
                        </div>
                        {active === item.value && (
                            <div
                                role="status"
                                className="pointer-events-none absolute -top-1 right-12 z-10 rounded-md border border-border bg-card px-2 py-1 text-xs shadow"
                            >
                                <span className="font-bold tabular-nums">
                                    {item.share.toFixed(1)}%
                                </span>{' '}
                                <span className="text-muted-foreground">
                                    {shareOf}
                                </span>
                            </div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
