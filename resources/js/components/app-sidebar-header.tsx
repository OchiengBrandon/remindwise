import { Link, usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { BranchSwitcher } from '@/components/layout/branch-switcher';
import { CommandPalette } from '@/components/layout/command-palette';
import { NotificationsBell } from '@/components/layout/notifications-bell';
import { QuickCreate } from '@/components/layout/quick-create';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTrans } from '@/lib/i18n';
import { NAV_GROUP_META, activeEntry, useNavigation } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** Pills for the pages of the current section (the rail picks the section). */
function SectionPills() {
    const __ = useTrans();
    const nav = useNavigation();
    const { currentUrl } = useCurrentUrl();
    const current = activeEntry(nav, currentUrl);
    const group = current?.group ?? 'workspace';
    const entries = nav.filter((n) => n.group === group);

    if (entries.length === 0) return null;

    return (
        <nav
            aria-label={__(NAV_GROUP_META[group].label)}
            className="-mx-1 flex min-w-0 [scrollbar-width:none] items-center gap-2 overflow-x-auto px-1 py-1"
        >
            {entries.map((entry) => {
                const active = current?.key === entry.key;
                return (
                    <Link
                        key={entry.key}
                        href={entry.href}
                        prefetch
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            'inline-flex h-10 shrink-0 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                            active
                                ? 'bg-foreground text-background'
                                : 'bg-card text-muted-foreground hover:bg-accent hover:text-foreground',
                        )}
                    >
                        <entry.icon className="size-4" aria-hidden />
                        {entry.title}
                        {entry.badge !== undefined && entry.badge > 0 && (
                            <span className="rounded-full bg-primary px-1.5 text-[11px] leading-5 font-semibold text-primary-foreground">
                                {entry.badge}
                            </span>
                        )}
                    </Link>
                );
            })}
        </nav>
    );
}

/** Top bar: section pills, search (⌘K), branch, quick-create, notifications; breadcrumbs below (spec 23 §2). */
export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { tenant } = usePage().props;

    return (
        <header className="flex shrink-0 flex-col gap-2 px-4 pt-4 md:px-6 md:pt-5">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="size-10 rounded-full bg-card md:hidden" />
                <div className="min-w-0 flex-1">{tenant?.in_context && <SectionPills />}</div>
                {tenant?.in_context && (
                    <div className="flex shrink-0 items-center gap-2">
                        <CommandPalette />
                        <BranchSwitcher />
                        <QuickCreate />
                        <NotificationsBell />
                    </div>
                )}
            </div>
            {breadcrumbs.length > 1 && (
                <div className="min-w-0 px-1">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            )}
        </header>
    );
}
