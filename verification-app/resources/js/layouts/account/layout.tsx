import type { PropsWithChildren } from 'react';
import { PageHeader } from '@/components/page-header';
import { SectionTabs } from '@/components/section-tabs';
import { edit as editProfile } from '@/routes/account/profile';
import { edit as editSecurity } from '@/routes/account/security';

/**
 * A staff member's own account.
 */
export default function AccountLayout({ children }: PropsWithChildren) {
    return (
        <>
            <PageHeader
                title="My account"
                description="Your name, password and two-factor recovery codes. Your email address, role and practices are managed by an admin."
            />
            <SectionTabs
                label="My account"
                tabs={[
                    { title: 'Profile', href: editProfile() },
                    { title: 'Password and two-factor', href: editSecurity() },
                ]}
            />
            <div className="max-w-2xl rounded-2xl border border-border bg-card p-6 md:p-8">
                {children}
            </div>
        </>
    );
}
