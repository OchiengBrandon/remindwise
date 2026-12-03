import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { BranchSwitcher } from '@/components/layout/branch-switcher';
import { CommandPalette } from '@/components/layout/command-palette';
import { NotificationsBell } from '@/components/layout/notifications-bell';
import { QuickCreate } from '@/components/layout/quick-create';
import { NavUser } from '@/components/nav-user';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTrans } from '@/lib/i18n';
import { NAV_GROUP_META, activeEntry, useNavigation } from '@/lib/navigation';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** Top bar: menu toggle (phones), current page, search (⌘K), branch, quick-create, notifications, account (spec 23 §2). */
export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { tenant } = usePage().props;
    const __ = useTrans();
    const nav = useNavigation();
    const { currentUrl } = useCurrentUrl();
    const current = activeEntry(nav, currentUrl);

    return (
        <header className="flex shrink-0 flex-col gap-2 px-4 pt-4 md:px-6 md:pt-5">
            <div className="flex items-center gap-2">
                <SidebarTrigger
                    className="size-10 shrink-0 rounded-full bg-card md:hidden"
                    aria-label={__('Show or hide the menu')}
                />
                <div className="min-w-0 flex-1">
                    {breadcrumbs.length > 1 ? (
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    ) : (
                        current && (
                            <p className="truncate text-sm text-muted-foreground">
                                {__(NAV_GROUP_META[current.group].label)}
                                <span className="px-1.5" aria-hidden>
                                    /
                                </span>
                                <span className="font-medium text-foreground">{current.title}</span>
                            </p>
                        )
                    )}
                </div>
                <div className="flex shrink-0 items-center gap-2">
                    {tenant?.in_context && (
                        <>
                            <CommandPalette />
                            <BranchSwitcher />
                            <QuickCreate />
                            <NotificationsBell />
                        </>
                    )}
                    <NavUser />
                </div>
            </div>
        </header>
    );
}
