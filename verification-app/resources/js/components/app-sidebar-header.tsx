import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { isProduction } = usePage().props;

    return (
        <header className="flex h-14 shrink-0 items-center gap-3 border-b border-border bg-card px-4 md:px-6">
            <SidebarTrigger className="-ml-1" />
            <Breadcrumbs breadcrumbs={breadcrumbs} />
            {!isProduction && (
                <span
                    className="ml-auto rounded-full bg-[#FCEFD9] px-3 py-1 text-xs font-bold text-[#7A4E0B]"
                    title="This is a test system. Never enter real patient information here."
                >
                    Test system · fake data only
                </span>
            )}
        </header>
    );
}
