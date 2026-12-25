import { Head } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { UploadForm } from '@/components/imports/upload-form';
import type { UploadPageProps } from '@/components/imports/upload-form';
import { worklist } from '@/routes';
import { store } from '@/routes/schedules';

/**
 * Step 1 of a schedule import: the practice, the form to use, and the file.
 */
export default function ScheduleCreate(props: UploadPageProps) {
    return (
        <>
            <Head title="Import a schedule" />
            <PageHeader
                title="Import a schedule"
                description="Upload a practice's upcoming appointments (an export from its practice software, as .xlsx or .csv). Each appointment becomes a Pending verification, unassigned on the worklist and due before the appointment."
            />
            <UploadForm
                {...props}
                store={store}
                title="Upload"
                intro="Step 1 of 3. Next you’ll match the columns (patient name, date of birth and appointment date are needed), then check the rows before anything is created."
                practicePrompt="Choose the practice whose schedule this is"
                fileLabel="Schedule"
            />
        </>
    );
}

ScheduleCreate.layout = {
    breadcrumbs: [{ title: 'Worklist', href: worklist() }],
};
