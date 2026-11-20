import { NavMain } from '@/components/nav-main';
import { NavProjects } from '@/components/nav-projects';
import { Sidebar, SidebarContent, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem, } from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { Link } from '@inertiajs/react';
import AppLogo from './app-logo';

// the person's own links first (see useSidebarLinks), the project list last: a long
// project list then grows down without pushing the links out of view
export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="h-14 justify-center border-b border-sidebar-border">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild tooltip="Nexo" className="h-10 hover:bg-transparent">
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            {/* the icon rail scrolls too, with no bar in its 48 px, so no row ends out of reach */}
            <SidebarContent className="gap-4 py-3 group-data-[collapsible=icon]:overflow-x-hidden group-data-[collapsible=icon]:overflow-y-auto group-data-[collapsible=icon]:[scrollbar-width:none]">
                <NavMain />
                <NavProjects />
            </SidebarContent>
        </Sidebar>
    );
}
