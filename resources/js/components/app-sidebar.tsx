import { Building2, History, LayoutGrid, ShieldCheck, Users } from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { TenantSwitcher } from '@/components/tenant-switcher';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { dashboard } from '@/routes';
import { index as auditIndex } from '@/routes/audit';
import { index as branchesIndex } from '@/routes/branches';
import { index as rolesIndex } from '@/routes/roles';
import { index as usersIndex } from '@/routes/users';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const __ = useTrans();
    // Built at render time so `{tenant}` resolves to the active workspace.
    const can = useCan();
    const mainNavItems: NavItem[] = [
        { title: __('Dashboard'), href: dashboard(), icon: LayoutGrid },
        ...(can('users.manage') ? [{ title: __('Users'), href: usersIndex(), icon: Users }] : []),
        ...(can('roles.manage')
            ? [{ title: __('Roles'), href: rolesIndex(), icon: ShieldCheck }]
            : []),
        ...(can('settings.manage')
            ? [{ title: __('Branches'), href: branchesIndex(), icon: Building2 }]
            : []),
        ...(can('audit.view')
            ? [{ title: __('Audit log'), href: auditIndex(), icon: History }]
            : []),
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <TenantSwitcher />
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
