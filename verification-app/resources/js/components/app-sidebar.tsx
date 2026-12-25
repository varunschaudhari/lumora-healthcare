import { Link, usePage } from '@inertiajs/react';
import {
    ClipboardList,
    FilePlus2,
    LayoutGrid,
    LineChart,
    ListTodo,
    Search,
    Settings,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { dashboard, search, worklist } from '@/routes';
import { index as employeesIndex } from '@/routes/employees';
import { index as reportsIndex } from '@/routes/reports';
import { index as settingsIndex } from '@/routes/settings';
import { create, index as verificationsIndex } from '@/routes/verifications';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth, session } = usePage().props;
    const { currentUrl } = useCurrentUrl();

    const items: NavItem[] = [
        { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
        { title: 'Worklist', href: worklist(), icon: ListTodo },
        { title: 'New Verification', href: create(), icon: FilePlus2 },
        {
            title: 'All Verifications',
            href: verificationsIndex(),
            icon: ClipboardList,
            // A record and its edit page belong here; the new-verification page doesn't.
            isActive:
                currentUrl.startsWith('/verifications') &&
                !currentUrl.startsWith('/verifications/create'),
        },
        {
            title: 'Patient Search',
            href: search(),
            icon: Search,
            // A patient's history page belongs here too.
            isActive:
                currentUrl.startsWith('/search') ||
                currentUrl.startsWith('/patients/'),
        },
        { title: 'Reports', href: reportsIndex(), icon: LineChart },
        ...(auth.user.isAdmin
            ? [
                  { title: 'Employees', href: employeesIndex(), icon: Users },
                  { title: 'Settings', href: settingsIndex(), icon: Settings },
              ]
            : []),
    ];

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="py-4">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="hover:bg-transparent"
                        >
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <p className="mx-2 rounded-lg bg-white/5 px-3 py-2 text-xs leading-relaxed text-sidebar-foreground/80 group-data-[collapsible=icon]:hidden">
                    Session ends after {session.idleMinutes} minutes without
                    activity.
                </p>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
