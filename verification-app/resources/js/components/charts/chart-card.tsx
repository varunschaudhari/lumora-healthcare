import { Table2, BarChart3 } from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';

/**
 * A chart in a card, with its title and a "Show table" switch: every chart
 * has a table with the same numbers, for screen readers, keyboard users and
 * anyone who'd rather read figures.
 */
export function ChartCard({
    title,
    subtitle,
    legend,
    table,
    actions,
    children,
    className = '',
}: {
    title: string;
    subtitle?: ReactNode;
    legend?: ReactNode;
    table: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    const [showTable, setShowTable] = useState(false);
    const id = useId();

    return (
        <section
            aria-labelledby={`${id}-title`}
            className={`min-w-0 rounded-2xl border border-border bg-card p-5 ${className}`}
        >
            <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <h2 id={`${id}-title`} className="text-base font-bold">
                        {title}
                    </h2>
                    {subtitle && (
                        <p className="text-sm text-muted-foreground">
                            {subtitle}
                        </p>
                    )}
                </div>
                <div className="flex items-center gap-3">
                    {actions}
                    <button
                        type="button"
                        aria-pressed={showTable}
                        onClick={() => setShowTable((value) => !value)}
                        className="inline-flex min-h-8 items-center gap-1 text-sm font-semibold text-[#14625F] underline-offset-2 hover:underline"
                    >
                        {showTable ? (
                            <BarChart3 className="size-4" aria-hidden="true" />
                        ) : (
                            <Table2 className="size-4" aria-hidden="true" />
                        )}
                        {showTable ? 'Show chart' : 'Show table'}
                    </button>
                </div>
            </div>
            {!showTable && legend}
            {showTable ? (
                <div className="overflow-x-auto">{table}</div>
            ) : (
                children
            )}
        </section>
    );
}

/** A line key or swatch and a name, for chart legends. */
export function LegendItem({
    color,
    label,
    shape = 'line',
}: {
    color: string;
    label: string;
    shape?: 'line' | 'box';
}) {
    return (
        <span className="inline-flex items-center gap-1.5 text-sm text-muted-foreground">
            <span
                aria-hidden="true"
                className={
                    shape === 'line'
                        ? 'h-0.5 w-4 rounded'
                        : 'size-2.5 rounded-sm'
                }
                style={{ background: color }}
            />
            {label}
        </span>
    );
}

/** A plain data table for a chart's "Show table" view. */
export function DataTable({
    columns,
    rows,
    caption,
}: {
    columns: string[];
    rows: (string | number)[][];
    caption: string;
}) {
    return (
        <table className="w-full text-sm tabular-nums">
            <caption className="sr-only">{caption}</caption>
            <thead>
                <tr className="text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                    {columns.map((column, i) => (
                        <th
                            key={column}
                            scope="col"
                            className={`border-b border-border py-2 pr-3 ${i > 0 ? 'text-right' : ''}`}
                        >
                            {column}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {rows.map((row, r) => (
                    <tr key={r}>
                        {row.map((cell, i) =>
                            i === 0 ? (
                                <th
                                    key={i}
                                    scope="row"
                                    className="border-b border-border py-2 pr-3 text-left font-normal"
                                >
                                    {cell}
                                </th>
                            ) : (
                                <td
                                    key={i}
                                    className="border-b border-border py-2 pr-3 text-right"
                                >
                                    {cell}
                                </td>
                            ),
                        )}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
