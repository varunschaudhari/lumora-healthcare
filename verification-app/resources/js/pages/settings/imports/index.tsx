import { Head, Link } from '@inertiajs/react';
import { FileUp } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { index as settingsIndex } from '@/routes/settings';
import { create, show } from '@/routes/settings/imports';
import type { Paginated } from '@/types/verification';

type Row = {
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
 * Import history: every spreadsheet uploaded, newest first.
 */
export default function ImportsIndex({ imports }: { imports: Paginated<Row> }) {
    return (
        <>
            <Head title="Data import" />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div className="max-w-2xl">
                    <h2 className="text-lg font-bold">Data import</h2>
                    <p className="text-sm text-muted-foreground">
                        Bring verifications in from a spreadsheet (in Google
                        Sheets: File → Download → .xlsx or .csv). Each import is
                        checked row by row first, and possible duplicate
                        patients are never merged without your decision. Use
                        fake or de-identified data until the hosting agreement
                        (BAA) is signed.
                    </p>
                </div>
                <Button asChild>
                    <Link href={create()}>
                        <FileUp className="size-4" aria-hidden="true" />
                        New import
                    </Link>
                </Button>
            </div>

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
                                'Imported',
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
        </>
    );
}

ImportsIndex.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
