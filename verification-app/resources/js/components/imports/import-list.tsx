import { Link } from '@inertiajs/react';
import { Pagination } from '@/components/verification/verification-results';
import { formatDateTime } from '@/lib/format';
import type { show as settingsShow } from '@/routes/settings/imports';
import type { Paginated } from '@/types/verification';

export type ImportRow = {
    id: string;
    fileName: string;
    practice: string;
    formType: string;
    status: string;
    statusLabel: string;
    totalRows: number;
    importedRows: number;
    errorRows: number;
    uploadedBy: string;
    createdAt: string | null;
};

/**
 * Every spreadsheet uploaded, newest first.
 */
export function ImportList({
    imports,
    show,
    importedLabel = 'Imported',
}: {
    imports: Paginated<ImportRow>;
    show: typeof settingsShow;
    importedLabel?: string;
}) {
    return (
        <>
            <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                <table className="w-full min-w-[860px] text-sm">
                    <thead>
                        <tr className="text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            {[
                                'File',
                                'Practice',
                                'Form',
                                'Status',
                                'Rows',
                                importedLabel,
                                'Errors',
                                'Uploaded',
                            ].map((heading) => (
                                <th
                                    key={heading}
                                    scope="col"
                                    className="border-b border-border px-4 py-3"
                                >
                                    {heading}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {imports.data.length === 0 && (
                            <tr>
                                <td
                                    colSpan={8}
                                    className="px-4 py-10 text-center text-muted-foreground"
                                >
                                    No imports yet.
                                </td>
                            </tr>
                        )}
                        {imports.data.map((row) => (
                            <tr key={row.id}>
                                <td className="border-b border-border px-4 py-3">
                                    <Link
                                        href={show(row.id)}
                                        className="font-semibold break-all text-[#14625F] underline-offset-2 hover:underline"
                                    >
                                        {row.fileName}
                                    </Link>
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {row.practice}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {row.formType === 'full' ? 'Full' : 'Short'}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {row.statusLabel}
                                </td>
                                <td className="border-b border-border px-4 py-3 tabular-nums">
                                    {row.totalRows.toLocaleString('en-US')}
                                </td>
                                <td className="border-b border-border px-4 py-3 tabular-nums">
                                    {row.importedRows.toLocaleString('en-US')}
                                </td>
                                <td className="border-b border-border px-4 py-3 tabular-nums">
                                    {row.errorRows.toLocaleString('en-US')}
                                </td>
                                <td className="border-b border-border px-4 py-3 text-muted-foreground">
                                    {row.uploadedBy},{' '}
                                    {formatDateTime(row.createdAt)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Pagination records={imports} countLabel="uploads" />
        </>
    );
}
