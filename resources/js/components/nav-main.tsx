import { Link } from '@inertiajs/react';
import { Pin, PinOff } from 'lucide-react';
import { useState } from 'react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTrans } from '@/lib/i18n';
import type { NavEntry } from '@/lib/navigation';
import { readFavourites, toggleFavourite, writeFavourites } from '@/lib/navigation';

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
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{label}</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => {
                    const pinned = favourites.includes(item.key);
                    return (
                        <SidebarMenuItem key={item.key}>
                            <SidebarMenuButton
                                asChild
                                isActive={isCurrentUrl(item.href)}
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
                            <SidebarMenuAction
                                showOnHover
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
            <NavList
                label={__('Navigation')}
                items={items}
                favourites={favourites}
                onToggle={toggle}
            />
        </>
    );
}
