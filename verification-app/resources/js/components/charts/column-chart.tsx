import { useState } from 'react';
import {
    formatCount,
    labelEvery,
    niceTicks,
    useWidth,
} from '@/components/charts/scale';

export type Column = {
    key: string;
    label: string;
    value: number;
    note?: string;
};

const HEIGHT = 220;
const MARGIN = { top: 16, right: 12, bottom: 28, left: 36 };

/**
 * Counts per day as thin columns in one colour, rounded at the top and
 * square on the baseline. Only the highest column is labelled; hover or
 * focus shows each value. An optional dashed line marks the average.
 */
export function ColumnChart({
    data,
    average,
    averageLabel = 'Average',
    ariaLabel,
}: {
    data: Column[];
    average?: number | null;
    averageLabel?: string;
    ariaLabel: string;
}) {
    const [ref, width] = useWidth<HTMLDivElement>();
    const [active, setActive] = useState<number | null>(null);

    const plotWidth = Math.max(0, width - MARGIN.left - MARGIN.right);
    const plotHeight = HEIGHT - MARGIN.top - MARGIN.bottom;
    const ticks = niceTicks(
        Math.max(0, average ?? 0, ...data.map((d) => d.value)),
    );
    const top = ticks[ticks.length - 1];
    const band = data.length > 0 ? plotWidth / data.length : 0;
    const barWidth = Math.max(2, Math.min(24, band * 0.6));
    const y = (value: number) =>
        MARGIN.top + plotHeight - (value / top) * plotHeight;
    const every = labelEvery(data.length, Math.floor(plotWidth / 64));
    const highest = data.reduce(
        (best, d, i) => (d.value > (data[best]?.value ?? -1) ? i : best),
        0,
    );

    const column = (i: number, value: number) => {
        const x = MARGIN.left + i * band + (band - barWidth) / 2;
        const h = Math.max(0, plotHeight - (y(value) - MARGIN.top));
        const r = Math.min(4, barWidth / 2, h);
        const base = MARGIN.top + plotHeight;

        // Rounded data end at the top, square at the baseline.
        return `M${x},${base} V${base - h + r} Q${x},${base - h} ${x + r},${base - h} H${x + barWidth - r} Q${x + barWidth},${base - h} ${x + barWidth},${base - h + r} V${base} Z`;
    };

    const point = active !== null ? data[active] : null;

    return (
        <div ref={ref} className="relative">
            {width > 0 && (
                <svg
                    width={width}
                    height={HEIGHT}
                    role="img"
                    aria-label={ariaLabel}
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
                    {data.map((d, i) => (
                        <g key={d.key}>
                            {d.value > 0 && (
                                <path
                                    d={column(i, d.value)}
                                    fill="var(--chart-1)"
                                    opacity={
                                        active === null || active === i
                                            ? 1
                                            : 0.6
                                    }
                                />
                            )}
                            {i === highest && d.value > 0 && (
                                <text
                                    x={MARGIN.left + i * band + band / 2}
                                    y={y(d.value) - 4}
                                    textAnchor="middle"
                                    className="fill-foreground text-[11px] font-semibold tabular-nums"
                                >
                                    {formatCount(d.value)}
                                </text>
                            )}
                            {i % every === 0 && (
                                <text
                                    x={MARGIN.left + i * band + band / 2}
                                    y={HEIGHT - 8}
                                    textAnchor="middle"
                                    className="fill-[var(--chart-ink-2)] text-[11px]"
                                >
                                    {d.label}
                                </text>
                            )}
                            <rect
                                x={MARGIN.left + i * band}
                                y={MARGIN.top}
                                width={band}
                                height={plotHeight}
                                fill="transparent"
                                tabIndex={0}
                                aria-label={`${d.label}: ${d.value}${d.note ? `, ${d.note}` : ''}`}
                                onPointerEnter={() => setActive(i)}
                                onPointerLeave={() => setActive(null)}
                                onFocus={() => setActive(i)}
                                onBlur={() => setActive(null)}
                                className="outline-none"
                            />
                        </g>
                    ))}
                    {average !== undefined &&
                        average !== null &&
                        average > 0 && (
                            <g>
                                <line
                                    x1={MARGIN.left}
                                    x2={MARGIN.left + plotWidth}
                                    y1={y(average)}
                                    y2={y(average)}
                                    stroke="var(--chart-ink-2)"
                                    strokeWidth={1.5}
                                    strokeDasharray="6 4"
                                    pointerEvents="none"
                                />
                                {/* A halo in the card colour keeps the label readable over columns. */}
                                <text
                                    x={MARGIN.left + plotWidth}
                                    y={y(average) - 5}
                                    textAnchor="end"
                                    stroke="var(--card)"
                                    strokeWidth={4}
                                    paintOrder="stroke"
                                    pointerEvents="none"
                                    className="fill-[var(--chart-ink-2)] text-[11px] font-semibold"
                                >
                                    {averageLabel} {average.toFixed(1)}
                                </text>
                            </g>
                        )}
                </svg>
            )}
            {point !== null && active !== null && (
                <div
                    role="status"
                    className="pointer-events-none absolute top-0 z-10 rounded-md border border-border bg-card px-2 py-1 text-xs shadow"
                    style={
                        MARGIN.left + active * band > width / 2
                            ? {
                                  right:
                                      width - (MARGIN.left + active * band) + 4,
                              }
                            : { left: MARGIN.left + (active + 1) * band + 4 }
                    }
                >
                    <span className="font-bold tabular-nums">
                        {formatCount(point.value)}
                    </span>{' '}
                    <span className="text-muted-foreground">
                        {point.label}
                        {point.note ? ` (${point.note})` : ''}
                    </span>
                </div>
            )}
        </div>
    );
}
