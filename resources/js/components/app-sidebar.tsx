import { usePage } from '@inertiajs/react';
import { Settings, UserRound, UsersRound } from 'lucide-react';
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
import { pageTitles } from '@/lib/interface-labels';
import { index as groups } from '@/routes/access/groups';
import { index as users } from '@/routes/access/users';
import { edit as community } from '@/routes/community';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth } = usePage().props;
    const mainNavItems: NavItem[] = auth.access?.superadmin
        ? [
              { title: pageTitles.users, href: users(), icon: UserRound },
              {
                  title: pageTitles.userGroups,
                  href: groups(),
                  icon: UsersRound,
              },
              {
                  title: pageTitles.community,
                  href: community(),
                  icon: Settings,
              },
          ]
        : [];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <div>
                                <AppLogo />
                            </div>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {mainNavItems.length > 0 && <NavMain items={mainNavItems} />}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
