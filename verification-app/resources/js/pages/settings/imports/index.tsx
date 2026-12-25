import { Head, Link } from '@inertiajs/react';
import { FileUp } from 'lucide-react';
import { ImportList } from '@/components/imports/import-list';
import type { ImportRow } from '@/components/imports/import-list';
import { Button } from '@/components/ui/button';
import { index as settingsIndex } from '@/routes/settings';
import { create, show } from '@/routes/settings/imports';
import type { Paginated } from '@/types/verification';

/**
 * Verification history imports (the Google Sheets migration), newest first.
 */
export default function ImportsIndex({
    imports,
}: {
    imports: Paginated<ImportRow>;
}) {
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
                        (BAA) is signed. Appointment schedules are imported from
                        the Worklist.
                    </p>
                </div>
                <Button asChild>
                    <Link href={create()}>
                        <FileUp className="size-4" aria-hidden="true" />
                        New import
                    </Link>
                </Button>
            </div>
            <ImportList imports={imports} show={show} />
        </>
    );
}

ImportsIndex.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
