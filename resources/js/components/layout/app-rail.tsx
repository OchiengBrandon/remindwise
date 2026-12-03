import { Link, router, usePage } from '@inertiajs/react';
import { Check, LayoutGrid, Moon, Sparkles, Sun } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { UserMenuContent } from '@/components/user-menu-content';
import { useAppearance } from '@/hooks/use-appearance';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useInitials } from '@/hooks/use-initials';
import { useTrans } from '@/lib/i18n';
import type { NavEntry, NavGroup } from '@/lib/navigation';
import {
    NAV_GROUP_META,
    NAV_GROUPS,
    activeEntry,
    readFavourites,
    useNavigation,
} from '@/lib/navigation';
import { cn, toUrl } from '@/lib/utils';
import { changelog } from '@/routes';
import { index as workspacesIndex, switchMethod } from '@/routes/workspaces';

const circle =
    'relative flex size-11 shrink-0 items-center justify-center rounded-full transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 [&_svg]:size-[18px]';

function RailLink({
    href,
    label,
    active,
    children,
    badge,
}: {
    href: NavEntry['href'];
    label: string;
    active: boolean;
    children: React.ReactNode;
    badge?: number;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Link
                    href={href}
                    prefetch
                    aria-label={label}
                    aria-current={active ? 'page' : undefined}
                    className={cn(
                        circle,
                        active
                            ? 'bg-primary text-primary-foreground'
                            : 'bg-card text-muted-foreground hover:bg-accent hover:text-foreground',
                    )}
                >
                    {children}
                    {badge !== undefined && badge > 0 && (
                        <span className="absolute -end-0.5 -top-0.5 flex min-w-5 items-center justify-center rounded-full bg-brand-accent px-1 text-[10px] leading-5 font-semibold text-brand-accent-foreground">
                            {badge > 99 ? '99+' : badge}
                        </span>
                    )}
                </Link>
            </TooltipTrigger>
            <TooltipContent side="right">{label}</TooltipContent>
        </Tooltip>
    );
}

function WorkspaceMenu() {
    const { tenant, workspaces } = usePage().props;
    const __ = useTrans();
    if (!tenant) return null;

    const switchTo = (slug: string) => {
        if (slug === tenant.slug && tenant.in_context) return;
        router.post(
            switchMethod.url(slug),
            {},
            { onError: () => toast.error(__('Could not open the workspace. Please try again.')) },
        );
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={cn(circle, 'size-12 bg-foreground font-display text-sm text-background')}
                aria-label={__('Switch workspace')}
                title={tenant.name}
            >
                {tenant.name.slice(0, 2)}
            </DropdownMenuTrigger>
            <DropdownMenuContent side="right" align="start" className="min-w-56">
                <DropdownMenuLabel className="text-xs text-muted-foreground">
                    {__('Workspaces')}
                </DropdownMenuLabel>
                {workspaces.map((workspace) => (
                    <DropdownMenuItem key={workspace.id} onSelect={() => switchTo(workspace.slug)}>
                        <span className="truncate">{workspace.name}</span>
                        {workspace.id === tenant.id && (
                            <Check className="ms-auto size-4" aria-hidden />
                        )}
                    </DropdownMenuItem>
                ))}
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    onSelect={() => router.visit(workspacesIndex.url({ query: { choose: 1 } }))}
                >
                    <LayoutGrid className="size-4" aria-hidden />
                    {__('All workspaces')}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function UserMenu() {
    const { auth } = usePage().props;
    const initials = useInitials();
    if (!auth.user) return null;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={cn(circle, 'overflow-hidden bg-accent text-xs font-semibold')}
                aria-label={auth.user.name}
                data-test="sidebar-menu-button"
            >
                {auth.user.avatar ? (
                    <img src={auth.user.avatar} alt="" className="size-full object-cover" />
                ) : (
                    initials(auth.user.name)
                )}
            </DropdownMenuTrigger>
            <DropdownMenuContent side="right" align="end" className="min-w-56">
                <UserMenuContent user={auth.user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * Desktop navigation rail: workspace, one circle per section (opens its first page; the section's
 * pages show as pills in the top bar), pinned favourites, What's new, theme and the user menu.
 */
export function AppRail() {
    const __ = useTrans();
    const nav = useNavigation();
    const { currentUrl, isCurrentUrl } = useCurrentUrl();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const [favourites] = useState<string[]>(() => readFavourites());
    const current = activeEntry(nav, currentUrl);
    const pinned = favourites
        .map((k) => nav.find((n) => n.key === k))
        .filter((n): n is NavEntry => n !== undefined);
    const sections = NAV_GROUPS.map((group: NavGroup) => ({
        group,
        entries: nav.filter((n) => n.group === group),
    })).filter((s) => s.entries.length > 0);

    return (
        <aside
            className="sticky top-0 hidden h-svh w-[88px] shrink-0 flex-col items-center gap-3 overflow-y-auto py-5 md:flex"
            aria-label={__('Main menu')}
        >
            <WorkspaceMenu />
            <nav className="mt-4 flex flex-col items-center gap-3">
                {sections.map(({ group, entries }) => {
                    const Icon = NAV_GROUP_META[group].icon;
                    const unread = entries.reduce((sum, e) => sum + (e.badge ?? 0), 0);
                    return (
                        <RailLink
                            key={group}
                            href={entries[0].href}
                            label={__(NAV_GROUP_META[group].label)}
                            active={current?.group === group}
                            badge={unread}
                        >
                            <Icon aria-hidden />
                        </RailLink>
                    );
                })}
            </nav>
            {pinned.length > 0 && (
                <nav
                    className="flex flex-col items-center gap-3 border-t border-border pt-3"
                    aria-label={__('Favourites')}
                >
                    {pinned.map((entry) => (
                        <RailLink
                            key={entry.key}
                            href={entry.href}
                            label={entry.title}
                            active={current?.key === entry.key}
                            badge={entry.badge}
                        >
                            <entry.icon aria-hidden />
                        </RailLink>
                    ))}
                </nav>
            )}
            <div className="mt-auto flex flex-col items-center gap-3">
                <RailLink
                    href={changelog()}
                    label={__("What's new")}
                    active={isCurrentUrl(toUrl(changelog()))}
                >
                    <Sparkles aria-hidden />
                </RailLink>
                <Tooltip>
                    <TooltipTrigger asChild>
                        <button
                            type="button"
                            onClick={() =>
                                updateAppearance(resolvedAppearance === 'dark' ? 'light' : 'dark')
                            }
                            className={cn(
                                circle,
                                'bg-card text-muted-foreground hover:bg-accent hover:text-foreground',
                            )}
                            aria-label={
                                resolvedAppearance === 'dark'
                                    ? __('Use light theme')
                                    : __('Use dark theme')
                            }
                        >
                            {resolvedAppearance === 'dark' ? (
                                <Sun aria-hidden />
                            ) : (
                                <Moon aria-hidden />
                            )}
                        </button>
                    </TooltipTrigger>
                    <TooltipContent side="right">
                        {resolvedAppearance === 'dark'
                            ? __('Use light theme')
                            : __('Use dark theme')}
                    </TooltipContent>
                </Tooltip>
                <UserMenu />
            </div>
        </aside>
    );
}
