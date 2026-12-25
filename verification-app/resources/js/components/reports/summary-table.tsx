import type { ReactNode } from 'react';

/** Headline figures for one row: a practice, employee, payer or month. */
export type SummaryRow = {
    id?: string;
    name?: string;
    total: number;
    short: number;
    full: number;
    completed: number;
    failed: number;
    pending: number;
    successRate: number | null;
    failureRate: number | null;
};

export function formatRate(rate: number | null): string {
    return rate === null ? '—' : `${rate.toFixed(1)}%`;
}

export type Column<T> = {
    label: string;
    value: (row: T) => ReactNode;
    numeric?: boolean;
};

export const SUMMARY_COLUMNS: Column<SummaryRow>[] = [
    {
        label: 'Total',
        value: (r) => r.total.toLocaleString('en-US'),
        numeric: true,
    },
    {
        label: 'Completed',
        value: (r) => r.completed.toLocaleString('en-US'),
        numeric: true,
    },
    {
        label: 'Failed',
        value: (r) => r.failed.toLocaleString('en-US'),
        numeric: true,
    },
    {
        label: 'Pending',
        value: (r) => r.pending.toLocaleString('en-US'),
        numeric: true,
    },
    {
        label: 'Success rate',
        value: (r) => formatRate(r.successRate),
        numeric: true,
    },
];

/**
 * A table of figures, one row per practice, employee, payer or month, with
 * an optional total row. Numbers align in columns.
 */
export function FigureTable<T>({
    caption,
    nameLabel,
    rows,
    name,
    columns,
    total,
    empty = 'Nothing to show for these filters.',
}: {
    caption: string;
    nameLabel: string;
    rows: T[];
    name: (row: T) => ReactNode;
    columns: Column<T>[];
    total?: T | null;
    empty?: string;
}) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-sm">
                <caption className="sr-only">{caption}</caption>
                <thead>
                    <tr className="text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                        <th
                            scope="col"
                            className="border-b border-border py-2 pr-3"
                        >
                            {nameLabel}
                        </th>
                        {columns.map((column) => (
                            <th
                                key={column.label}
                                scope="col"
                                className={`border-b border-border px-2 py-2 whitespace-nowrap ${column.numeric ? 'text-right' : ''}`}
                            >
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.length === 0 && (
                        <tr>
                            <td
                                colSpan={columns.length + 1}
                                className="py-6 text-center text-muted-foreground"
                            >
                                {empty}
                            </td>
                        </tr>
                    )}
                    {rows.map((row, i) => (
                        <tr key={i}>
                            <th
                                scope="row"
                                className="border-b border-border py-2 pr-3 text-left font-semibold"
                            >
                                {name(row)}
                            </th>
                            {columns.map((column) => (
                                <td
                                    key={column.label}
                                    className={`border-b border-border px-2 py-2 ${column.numeric ? 'text-right tabular-nums' : ''}`}
                                >
                                    {column.value(row)}
                                </td>
                            ))}
                        </tr>
                    ))}
                    {total && rows.length > 0 && (
                        <tr className="font-bold">
                            <th scope="row" className="py-2 pr-3 text-left">
                                {name(total)}
                            </th>
                            {columns.map((column) => (
                                <td
                                    key={column.label}
                                    className={`px-2 py-2 ${column.numeric ? 'text-right tabular-nums' : ''}`}
                                >
                                    {column.value(total)}
                                </td>
                            ))}
                        </tr>
                    )}
                </tbody>
            </table>
        </div>
    );
}
