import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';

/**
 * The sidebar menu. Sections that aren't built yet are listed, but greyed
 * out with the phase they arrive in.
 */
export function NavMain({ items }: { items: NavItem[] }) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarMenu>
                {items.map((item) =>
                    item.comingIn ? (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                aria-disabled="true"
                                tooltip={{
                                    children: `${item.title}: coming in ${item.comingIn}`,
                                }}
                                className="cursor-default text-sidebar-foreground/60 hover:bg-transparent hover:text-sidebar-foreground/60"
                            >
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                            </SidebarMenuButton>
                            <SidebarMenuBadge className="text-[10px] font-semibold text-sidebar-foreground/60">
                                {item.comingIn}
                            </SidebarMenuBadge>
                        </SidebarMenuItem>
                    ) : (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={
                                    item.isActive ??
                                    isCurrentOrParentUrl(item.href)
                                }
                                tooltip={{ children: item.title }}
                                className="h-10 font-semibold data-[active=true]:[&>svg]:text-[#F7C97E]"
                            >
                                <Link href={item.href} prefetch>
                                    {item.icon && <item.icon />}
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    ),
                )}
            </SidebarMenu>
        </SidebarGroup>
    );
}
