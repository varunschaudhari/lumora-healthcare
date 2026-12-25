import { Head } from '@inertiajs/react';
import { UploadForm } from '@/components/imports/upload-form';
import type { UploadPageProps } from '@/components/imports/upload-form';
import { index as settingsIndex } from '@/routes/settings';
import { store } from '@/routes/settings/imports';

/**
 * Step 1 of a history import: the practice, the form the rows fill, and the file.
 */
export default function ImportCreate(props: UploadPageProps) {
    return (
        <>
            <Head title="New import" />
            <UploadForm
                {...props}
                store={store}
                title="New import"
                intro="Step 1 of 3. Next you’ll match the columns, then check the rows before anything is imported."
                practicePrompt="Choose the practice these verifications belong to"
                fileLabel="Spreadsheet"
            />
        </>
    );
}

ImportCreate.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
