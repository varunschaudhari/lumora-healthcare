import type { InertiaLinkProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';

export type SectionTab = {
    title: string;
    href?: NonNullable<InertiaLinkProps['href']>;
    /** Listed but not available yet, e.g. "Phase 6". */
    comingIn?: string;
};

/**
 * Tabs across the top of a section (Settings, My account).
 */
export function SectionTabs({
    tabs,
    label,
}: {
    tabs: SectionTab[];
    label: string;
}) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <nav aria-label={label} className="mb-6 flex flex-wrap gap-2">
            {tabs.map((tab) => {
                if (!tab.href || tab.comingIn) {
                    return (
                        <span
                            key={tab.title}
                            aria-disabled="true"
                            className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-dashed border-input px-4 text-sm font-semibold text-muted-foreground"
                        >
                            {tab.title}
                            {tab.comingIn && (
                                <span className="text-[11px] font-bold">
                                    {tab.comingIn}
                                </span>
                            )}
                        </span>
                    );
                }

                const active = isCurrentOrParentUrl(tab.href);

                return (
                    <Link
                        key={toUrl(tab.href)}
                        href={tab.href}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            'inline-flex min-h-10 items-center rounded-lg border px-4 text-sm font-semibold transition-colors',
                            active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-input bg-card text-foreground hover:bg-secondary',
                        )}
                    >
                        {tab.title}
                    </Link>
                );
            })}
        </nav>
    );
}
