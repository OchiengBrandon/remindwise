import { LayoutGrid, ShieldCheck } from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { TenantSwitcher } from '@/components/tenant-switcher';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { dashboard } from '@/routes';
import { index as rolesIndex } from '@/routes/roles';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const __ = useTrans();
    // Built at render time so `{tenant}` resolves to the active workspace.
    const can = useCan();
    const mainNavItems: NavItem[] = [
        { title: __('Dashboard'), href: dashboard(), icon: LayoutGrid },
        ...(can('roles.manage')
            ? [{ title: __('Roles'), href: rolesIndex(), icon: ShieldCheck }]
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
