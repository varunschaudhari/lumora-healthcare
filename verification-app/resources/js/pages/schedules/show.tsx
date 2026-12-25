import { ImportWorkflow } from '@/components/imports/import-workflow';
import type { ImportPageProps } from '@/components/imports/import-workflow';
import { worklist } from '@/routes';
import * as routes from '@/routes/schedules';

/**
 * One appointment schedule, step by step: each appointment becomes a
 * Pending verification on the worklist.
 */
export default function ScheduleShow(props: ImportPageProps) {
    return <ImportWorkflow {...props} routes={routes} backLabel="Schedules" />;
}

ScheduleShow.layout = {
    breadcrumbs: [{ title: 'Worklist', href: worklist() }],
};
