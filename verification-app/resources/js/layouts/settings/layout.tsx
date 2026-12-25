import type { PropsWithChildren } from 'react';
import { PageHeader } from '@/components/page-header';
import { SectionTabs } from '@/components/section-tabs';
import { auditLog, security } from '@/routes/settings';
import { index as importsIndex } from '@/routes/settings/imports';
import { edit as reportSettings } from '@/routes/settings/reports';
import { index as insuranceCompanies } from '@/routes/settings/insurance-companies';
import { index as practices } from '@/routes/settings/practices';

/**
 * Admin settings: practices, insurance companies, reports, security and the audit log.
 */
export default function SettingsLayout({ children }: PropsWithChildren) {
    return (
        <>
            <PageHeader eyebrow="Admins only" title="Settings" />
            <SectionTabs
                label="Settings"
                tabs={[
                    { title: 'Practices', href: practices() },
                    {
                        title: 'Insurance companies',
                        href: insuranceCompanies(),
                    },
                    { title: 'Working days', href: reportSettings() },
                    { title: 'Security', href: security() },
                    { title: 'Audit log', href: auditLog() },
                    { title: 'Data import', href: importsIndex() },
                ]}
            />
            {children}
        </>
    );
}
