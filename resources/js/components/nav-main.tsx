import { Link } from '@inertiajs/react';
import { Pin, PinOff } from 'lucide-react';
import { useState } from 'react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTrans } from '@/lib/i18n';
import type { NavEntry } from '@/lib/navigation';
import {
    NAV_GROUP_META,
    NAV_GROUPS,
    readFavourites,
    toggleFavourite,
    writeFavourites,
} from '@/lib/navigation';

function NavList({
    label,
    items,
    favourites,
    onToggle,
}: {
    label: string;
    items: NavEntry[];
    favourites: string[];
    onToggle: (key: string) => void;
}) {
    const __ = useTrans();
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <SidebarGroup className="px-3 py-1">
            <SidebarGroupLabel className="text-[11px] font-semibold tracking-wider text-sidebar-foreground/50 uppercase">
                {label}
            </SidebarGroupLabel>
            <SidebarMenu className="gap-1">
                {items.map((item) => {
                    const pinned = favourites.includes(item.key);
                    return (
                        <SidebarMenuItem key={item.key}>
                            <SidebarMenuButton
                                asChild
                                isActive={isCurrentUrl(item.href)}
                                className="h-10 rounded-xl px-3 text-sidebar-foreground/75 group-data-[collapsible=icon]:!size-10 group-data-[collapsible=icon]:!p-3 hover:text-sidebar-foreground data-[active=true]:bg-primary/12 data-[active=true]:font-semibold data-[active=true]:text-primary dark:data-[active=true]:bg-primary/20 [&>svg]:size-[18px]"
                                tooltip={{
                                    children: item.shortcut
                                        ? `${item.title} (G ${item.shortcut.toUpperCase()})`
                                        : item.title,
                                }}
                            >
                                <Link href={item.href} prefetch>
                                    <item.icon />
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                            {item.badge !== undefined && item.badge > 0 && (
                                <SidebarMenuBadge className="top-2.5 rounded-full bg-brand-accent text-brand-accent-foreground group-hover/menu-item:opacity-0 peer-hover/menu-button:text-brand-accent-foreground">
                                    {item.badge}
                                </SidebarMenuBadge>
                            )}
                            <SidebarMenuAction
                                showOnHover
                                className="top-2.5 max-md:hidden"
                                onClick={() => onToggle(item.key)}
                                aria-label={
                                    pinned
                                        ? __('Unpin :item', { item: item.title })
                                        : __('Pin :item', { item: item.title })
                                }
                            >
                                {pinned ? <PinOff /> : <Pin />}
                            </SidebarMenuAction>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}

/** Sidebar navigation with pinned favourites on top (spec 23 §2). */
export function NavMain({ items }: { items: NavEntry[] }) {
    const __ = useTrans();
    const [favourites, setFavourites] = useState<string[]>(() => readFavourites());
    const toggle = (key: string) => {
        const next = toggleFavourite(favourites, key);
        setFavourites(next);
        writeFavourites(next);
    };
    const pinned = favourites
        .map((k) => items.find((i) => i.key === k))
        .filter((i): i is NavEntry => i !== undefined);

    return (
        <>
            {pinned.length > 0 && (
                <NavList
                    label={__('Favourites')}
                    items={pinned}
                    favourites={favourites}
                    onToggle={toggle}
                />
            )}
            {NAV_GROUPS.map((group) => {
                const entries = items.filter((i) => i.group === group);
                return entries.length === 0 ? null : (
                    <NavList
                        key={group}
                        label={__(NAV_GROUP_META[group].label)}
                        items={entries}
                        favourites={favourites}
                        onToggle={toggle}
                    />
                );
            })}
        </>
    );
}
