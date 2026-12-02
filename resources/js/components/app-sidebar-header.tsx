import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { BranchSwitcher } from '@/components/layout/branch-switcher';
import { CommandPalette } from '@/components/layout/command-palette';
import { NotificationsBell } from '@/components/layout/notifications-bell';
import { QuickCreate } from '@/components/layout/quick-create';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** Top bar: breadcrumbs, search (⌘K), branch, quick-create, notifications (spec 23 §2). */
export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { tenant } = usePage().props;

    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12">
            <SidebarTrigger className="-ms-1" />
            <div className="min-w-0 flex-1">
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            {tenant?.in_context && (
                <div className="flex items-center gap-1">
                    <CommandPalette />
                    <BranchSwitcher />
                    <QuickCreate />
                    <NotificationsBell />
                </div>
            )}
        </header>
    );
}
