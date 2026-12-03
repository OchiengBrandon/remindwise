import { Link, router } from '@inertiajs/react';
import { LogOut, Moon, Sparkles, Sun } from 'lucide-react';
import { NavMain } from '@/components/nav-main';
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
    SidebarTrigger,
} from '@/components/ui/sidebar';
import { useAppearance } from '@/hooks/use-appearance';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useLive } from '@/hooks/use-live';
import { useTrans } from '@/lib/i18n';
import { useNavigation } from '@/lib/navigation';
import { changelog, logout } from '@/routes';

/**
 * Main menu: workspace at the top with the fold button, every page by section with labels (folding
 * to icons on desktop with ⌘B or the button, sliding in on phones), then install, What's new, the
 * theme switch and sign out at the bottom. The account menu is the avatar in the top bar.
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
            <SidebarHeader className="flex-row items-center gap-1 p-3 group-data-[collapsible=icon]:flex-col">
                <div className="min-w-0 flex-1 group-data-[collapsible=icon]:flex-none">
                    <TenantSwitcher />
                </div>
                <SidebarTrigger
                    className="hidden size-9 shrink-0 rounded-full text-muted-foreground hover:text-foreground md:inline-flex"
                    aria-label={__('Show or hide the menu')}
                    title={__('Show or hide the menu')}
                />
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
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            tooltip={__('Sign out')}
                            className="h-10 rounded-xl px-3 text-muted-foreground group-data-[collapsible=icon]:!size-10 group-data-[collapsible=icon]:!p-3 hover:text-destructive"
                        >
                            <Link
                                href={logout()}
                                as="button"
                                onClick={() => router.flushAll()}
                                data-test="sidebar-logout"
                            >
                                <LogOut />
                                <span>{__('Sign out')}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}
