import { Link, router } from '@inertiajs/react';
import { Moon, Sparkles, Sun } from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { InstallAppItem } from '@/components/system/install-app';
import { TenantSwitcher } from '@/components/tenant-switcher';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
} from '@/components/ui/sidebar';
import { useAppearance } from '@/hooks/use-appearance';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useLive } from '@/hooks/use-live';
import { useTrans } from '@/lib/i18n';
import { useNavigation } from '@/lib/navigation';
import { changelog } from '@/routes';

/**
 * Main menu: every page by section with labels, folding to icons on desktop (⌘B or the button in the
 * top bar) and sliding in on phones. What's new, the theme switch and the user menu sit at the bottom.
 */
export function AppSidebar() {
    const nav = useNavigation();
    const __ = useTrans();
    const { isCurrentUrl } = useCurrentUrl();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const dark = resolvedAppearance === 'dark';
    const themeLabel = dark ? __('Use light theme') : __('Use dark theme');
    // Unread replies badge in the menu updates as soon as a reply arrives.
    useLive('inbox', () => router.reload({ only: ['inbox_unread'] }));

    return (
        <Sidebar collapsible="icon" aria-label={__('Main menu')}>
            <SidebarHeader className="p-3">
                <TenantSwitcher />
            </SidebarHeader>

            <SidebarContent className="gap-1 py-1 group-data-[collapsible=icon]:overflow-y-auto">
                <NavMain items={nav} />
            </SidebarContent>

            <SidebarFooter className="gap-2 p-3">
                <SidebarMenu className="gap-1">
                    <InstallAppItem className="h-10 rounded-xl px-3 group-data-[collapsible=icon]:!size-10 group-data-[collapsible=icon]:!p-3" />
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            isActive={isCurrentUrl(changelog().url)}
                            tooltip={__("What's new")}
                            className="h-10 rounded-xl px-3 group-data-[collapsible=icon]:!size-10 group-data-[collapsible=icon]:!p-3"
                        >
                            <Link href={changelog()} prefetch>
                                <Sparkles />
                                <span>{__("What's new")}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            onClick={() => updateAppearance(dark ? 'light' : 'dark')}
                            tooltip={themeLabel}
                            className="h-10 rounded-xl px-3 group-data-[collapsible=icon]:!size-10 group-data-[collapsible=icon]:!p-3"
                        >
                            {dark ? <Sun /> : <Moon />}
                            <span>{themeLabel}</span>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <div className="rounded-2xl border border-sidebar-border bg-sidebar-accent/40 p-1 group-data-[collapsible=icon]:border-0 group-data-[collapsible=icon]:bg-transparent group-data-[collapsible=icon]:p-0">
                    <NavUser />
                </div>
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}
