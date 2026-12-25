import { ImportWorkflow } from '@/components/imports/import-workflow';
import type { ImportPageProps } from '@/components/imports/import-workflow';
import { index as settingsIndex } from '@/routes/settings';
import * as routes from '@/routes/settings/imports';

/**
 * One import of verification history (the Google Sheets migration), step by step.
 */
export default function ImportShow(props: ImportPageProps) {
    return (
        <ImportWorkflow {...props} routes={routes} backLabel="Data import" />
    );
}

ImportShow.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
