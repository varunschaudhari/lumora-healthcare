import { Head, Link } from '@inertiajs/react';
import { FileUp } from 'lucide-react';
import { ImportList } from '@/components/imports/import-list';
import type { ImportRow } from '@/components/imports/import-list';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { worklist } from '@/routes';
import { create, show } from '@/routes/schedules';
import type { Paginated } from '@/types/verification';

/**
 * Appointment schedules uploaded for your practices, newest first.
 */
export default function SchedulesIndex({
    imports,
}: {
    imports: Paginated<ImportRow>;
}) {
    return (
        <>
            <Head title="Schedules" />
            <PageHeader
                title="Schedules"
                description="Appointment schedules uploaded for your practices. Each appointment becomes a Pending verification on the worklist; an appointment that already has a verification for that date is left out."
                actions={
                    <Button asChild>
                        <Link href={create()}>
                            <FileUp className="size-4" aria-hidden="true" />
                            Import a schedule
                        </Link>
                    </Button>
                }
            />
            <ImportList imports={imports} show={show} importedLabel="Created" />
        </>
    );
}

SchedulesIndex.layout = {
    breadcrumbs: [{ title: 'Worklist', href: worklist() }],
};
