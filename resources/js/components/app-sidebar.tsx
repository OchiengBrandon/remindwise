import { Link } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { TenantSwitcher } from '@/components/tenant-switcher';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTrans } from '@/lib/i18n';
import { useNavigation } from '@/lib/navigation';
import { changelog } from '@/routes';

/** Full menu as a slide-in panel on phones; on larger screens the rail and top pills take over. */
export function AppSidebar() {
    const nav = useNavigation();
    const __ = useTrans();
    const { isCurrentUrl } = useCurrentUrl();
    const { isMobile } = useSidebar();

    if (!isMobile) return null;

    return (
        <Sidebar collapsible="offcanvas">
            <SidebarHeader>
                <TenantSwitcher />
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={nav} />
            </SidebarContent>

            <SidebarFooter>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild isActive={isCurrentUrl(changelog().url)}>
                            <Link href={changelog()} prefetch>
                                <Sparkles />
                                <span>{__("What's new")}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
