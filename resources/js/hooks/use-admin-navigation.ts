import { usePage } from '@inertiajs/react';
import { Settings, UserRound, UsersRound } from 'lucide-react';
import { pageTitles } from '@/lib/interface-labels';
import { index as groups } from '@/routes/access/groups';
import { index as users } from '@/routes/access/users';
import { edit as community } from '@/routes/community';
import type { NavItem } from '@/types';

export function useAdminNavigation(): NavItem[] {
    const { auth } = usePage().props;

    return auth.access?.superadmin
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
}
