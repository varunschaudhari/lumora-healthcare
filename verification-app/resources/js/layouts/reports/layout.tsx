import { usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { PageHeader } from '@/components/page-header';
import { SectionTabs } from '@/components/section-tabs';
import {
    failureReasons,
    insuranceCompanies,
    monthly,
    productivity,
} from '@/routes/reports';

/**
 * Reports: employees see their own productivity; admins see every report.
 */
export default function ReportsLayout({ children }: PropsWithChildren) {
    const { auth } = usePage().props;

    return (
        <>
            <PageHeader
                title="Reports"
                description={
                    auth.user.isAdmin
                        ? 'Counted from saved verifications by verification date, in US Central time. Drafts aren’t counted.'
                        : 'Your own productivity, counted from the verifications you recorded.'
                }
            />
            <SectionTabs
                label="Reports"
                tabs={[
                    { title: 'Employee productivity', href: productivity() },
                    ...(auth.user.isAdmin
                        ? [
                              { title: 'Monthly summary', href: monthly() },
                              {
                                  title: 'Insurance companies',
                                  href: insuranceCompanies(),
                              },
                              {
                                  title: 'Failure reasons',
                                  href: failureReasons(),
                              },
                          ]
                        : []),
                ]}
            />
            {children}
        </>
    );
}
