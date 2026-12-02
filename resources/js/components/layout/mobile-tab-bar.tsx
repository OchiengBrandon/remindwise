import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useNavigation } from '@/lib/navigation';
import { cn } from '@/lib/utils';

/** Bottom tab bar on phones (menu location `mobile_tabbar` from M03; first four entries until then). */
export function MobileTabBar() {
    const nav = useNavigation().slice(0, 4);
    const { isCurrentUrl } = useCurrentUrl();

    if (nav.length < 2) return null;

    return (
        <nav
            className="fixed inset-x-0 bottom-0 z-40 grid border-t bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden"
            style={{ gridTemplateColumns: `repeat(${nav.length}, minmax(0, 1fr))` }}
        >
            {nav.map((n) => (
                <Link
                    key={n.key}
                    href={n.href}
                    prefetch
                    className={cn(
                        'flex min-h-14 flex-col items-center justify-center gap-0.5 text-[11px]',
                        isCurrentUrl(n.href) ? 'text-primary' : 'text-muted-foreground',
                    )}
                >
                    <n.icon className="size-5" aria-hidden />
                    <span className="truncate">{n.title}</span>
                </Link>
            ))}
        </nav>
    );
}
