import { useState } from 'react';
import type { KeyboardEvent, PointerEvent } from 'react';
import {
    formatCount,
    labelEvery,
    niceTicks,
    useWidth,
} from '@/components/charts/scale';

export type TrendPoint = {
    key: string;
    label: string;
    completed: number;
    failed: number;
};

const SERIES = [
    { key: 'completed', label: 'Completed', color: 'var(--chart-1)' },
    { key: 'failed', label: 'Failed', color: 'var(--chart-2)' },
] as const;

const HEIGHT = 240;
const MARGIN = { top: 12, right: 44, bottom: 28, left: 36 };

/**
 * Completed and Failed over time as two lines. A crosshair follows the
 * pointer (or the arrow keys) and one tooltip lists both values; the values
 * at the right-hand end are labelled when they don't collide.
 */
export function TrendChart({ data }: { data: TrendPoint[] }) {
    const [ref, width] = useWidth<HTMLDivElement>();
    const [active, setActive] = useState<number | null>(null);

    const plotWidth = Math.max(0, width - MARGIN.left - MARGIN.right);
    const plotHeight = HEIGHT - MARGIN.top - MARGIN.bottom;
    const ticks = niceTicks(
        Math.max(0, ...data.flatMap((d) => [d.completed, d.failed])),
    );
    const top = ticks[ticks.length - 1];
    const x = (i: number) =>
        MARGIN.left +
        (data.length === 1
            ? plotWidth / 2
            : (i * plotWidth) / (data.length - 1));
    const y = (value: number) =>
        MARGIN.top + plotHeight - (value / top) * plotHeight;
    const every = labelEvery(data.length, Math.floor(plotWidth / 70));
    const last = data.length - 1;
    // Every nth label, and the last one too when it has room.
    const labelled = new Set<number>();
    for (let i = 0; i <= last; i += every) {
        labelled.add(i);
    }
    if (last > 0 && !labelled.has(last) && last % every >= every * 0.6) {
        labelled.add(last);
    }

    const path = (key: 'completed' | 'failed') =>
        data
            .map(
                (d, i) =>
                    `${i === 0 ? 'M' : 'L'}${x(i).toFixed(1)},${y(d[key]).toFixed(1)}`,
            )
            .join(' ');

    const pick = (event: PointerEvent<SVGRectElement>) => {
        const box = event.currentTarget.getBoundingClientRect();
        const relative = event.clientX - box.left;
        const step =
            data.length > 1 ? plotWidth / (data.length - 1) : plotWidth;
        setActive(Math.min(last, Math.max(0, Math.round(relative / step))));
    };

    const onKey = (event: KeyboardEvent<SVGSVGElement>) => {
        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            event.preventDefault();
            const from = active ?? last;
            setActive(
                Math.min(
                    last,
                    Math.max(0, from + (event.key === 'ArrowRight' ? 1 : -1)),
                ),
            );
        }
    };

    // End labels only when the two end values sit well apart.
    const endGap =
        last >= 0
            ? Math.abs(y(data[last].completed) - y(data[last].failed))
            : 0;
    const point = active !== null ? data[active] : null;

    return (
        <div ref={ref} className="relative">
            {width > 0 && (
                <svg
                    width={width}
                    height={HEIGHT}
                    role="img"
                    aria-label={`Completed and failed verifications, ${data[0]?.label} to ${data[last]?.label}. Use the left and right arrow keys to read each value, or Show table.`}
                    tabIndex={0}
                    onKeyDown={onKey}
                    onFocus={() => setActive((value) => value ?? last)}
                    onBlur={() => setActive(null)}
                    className="rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    {ticks.map((tick) => (
                        <g key={tick}>
                            <line
                                x1={MARGIN.left}
                                x2={MARGIN.left + plotWidth}
                                y1={y(tick)}
                                y2={y(tick)}
                                stroke={
                                    tick === 0
                                        ? 'var(--chart-axis)'
                                        : 'var(--chart-grid)'
                                }
                                strokeWidth={1}
                            />
                            <text
                                x={MARGIN.left - 8}
                                y={y(tick)}
                                dy="0.32em"
                                textAnchor="end"
                                className="fill-[var(--chart-ink-2)] text-[11px] tabular-nums"
                            >
                                {formatCount(tick)}
                            </text>
                        </g>
                    ))}
                    {data.map((d, i) =>
                        labelled.has(i) ? (
                            <text
                                key={d.key}
                                x={x(i)}
                                y={HEIGHT - 8}
                                textAnchor={
                                    data.length === 1
                                        ? 'middle'
                                        : i === 0
                                          ? 'start'
                                          : i === last
                                            ? 'end'
                                            : 'middle'
                                }
                                className="fill-[var(--chart-ink-2)] text-[11px]"
                            >
                                {d.label}
                            </text>
                        ) : null,
                    )}
                    {point !== null && active !== null && (
                        <line
                            x1={x(active)}
                            x2={x(active)}
                            y1={MARGIN.top}
                            y2={MARGIN.top + plotHeight}
                            stroke="var(--chart-axis)"
                            strokeWidth={1}
                        />
                    )}
                    {SERIES.map((series) => (
                        <path
                            key={series.key}
                            d={path(series.key)}
                            fill="none"
                            stroke={series.color}
                            strokeWidth={2}
                            strokeLinejoin="round"
                            strokeLinecap="round"
                        />
                    ))}
                    {SERIES.map((series) =>
                        last >= 0 ? (
                            <g key={series.key}>
                                <circle
                                    cx={x(active ?? last)}
                                    cy={y(data[active ?? last][series.key])}
                                    r={4}
                                    fill={series.color}
                                    stroke="var(--card)"
                                    strokeWidth={2}
                                />
                                {endGap >= 14 && active === null && (
                                    <text
                                        x={x(last) + 8}
                                        y={y(data[last][series.key])}
                                        dy="0.32em"
                                        className="fill-foreground text-[12px] font-semibold tabular-nums"
                                    >
                                        {formatCount(data[last][series.key])}
                                    </text>
                                )}
                            </g>
                        ) : null,
                    )}
                    <rect
                        x={MARGIN.left - 8}
                        y={MARGIN.top}
                        width={plotWidth + 16}
                        height={plotHeight}
                        fill="transparent"
                        onPointerMove={pick}
                        onPointerLeave={() => setActive(null)}
                    />
                </svg>
            )}
            {point !== null && active !== null && (
                <div
                    role="status"
                    className="pointer-events-none absolute top-2 z-10 min-w-36 rounded-lg border border-border bg-card px-3 py-2 text-sm shadow-md"
                    style={
                        x(active) > width / 2
                            ? { right: width - x(active) + 12 }
                            : { left: x(active) + 12 }
                    }
                >
                    <p className="mb-1 text-xs text-muted-foreground">
                        {point.label}
                    </p>
                    {SERIES.map((series) => (
                        <p key={series.key} className="flex items-center gap-2">
                            <span
                                aria-hidden="true"
                                className="h-0.5 w-3 rounded"
                                style={{ background: series.color }}
                            />
                            <span className="font-bold tabular-nums">
                                {formatCount(point[series.key])}
                            </span>
                            <span className="text-muted-foreground">
                                {series.label}
                            </span>
                        </p>
                    ))}
                </div>
            )}
        </div>
    );
}

export const TREND_SERIES = SERIES;
