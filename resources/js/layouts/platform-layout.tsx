import { OfflineBanner } from '@/components/system/offline-banner';
import { SessionExpiryModal } from '@/components/system/session-expiry-modal';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    Building,
    CreditCard,
    History,
    LogOut,
    Settings,
    ShieldHalf,
    Sparkles,
    UserCog,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import {
    changelog as platformChangelog,
    login as platformLogin,
    logout,
    profile,
} from '@/routes/platform';
import { index as auditIndex } from '@/routes/platform/audit';
import { index as operatorsIndex } from '@/routes/platform/operators';
import { index as plansIndex } from '@/routes/platform/plans';
import { index as platformSettingsIndex } from '@/routes/platform/settings';
import { index as systemIndex } from '@/routes/platform/system';
import { index as tenantsIndex } from '@/routes/platform/tenants';

/** Operator area shell: visually distinct from tenant workspaces. */
export default function PlatformLayout({ children }: { children: React.ReactNode }) {
    const __ = useTrans();
    const { operator } = usePage().props;
    const current = typeof window === 'undefined' ? '' : window.location.pathname;
    const abilities = new Set(operator?.abilities ?? []);

    const items = [
        {
            href: tenantsIndex.url(),
            label: __('Workspaces'),
            icon: Building,
            ability: 'platform.tenants.view',
        },
        {
            href: plansIndex.url(),
            label: __('Plans'),
            icon: CreditCard,
            ability: 'platform.plans.manage',
        },
        {
            href: operatorsIndex.url(),
            label: __('Platform users'),
            icon: ShieldHalf,
            ability: 'platform.users.manage',
        },
        {
            href: systemIndex.url(),
            label: __('System health'),
            icon: Activity,
            ability: 'platform.health.view',
        },
        {
            href: platformSettingsIndex.url(),
            label: __('Settings'),
            icon: Settings,
            ability: 'platform.settings.manage',
        },
        {
            href: auditIndex.url(),
            label: __('Audit log'),
            icon: History,
            ability: 'platform.audit.view',
        },
    ].filter((item) => abilities.has(item.ability));

    return (
        <div className="min-h-svh bg-muted/30">
            <OfflineBanner />
            <SessionExpiryModal loginUrl={platformLogin.url()} />
            <header className="sticky top-0 z-20 border-b bg-background/95 backdrop-blur">
                <div className="mx-auto flex max-w-7xl items-center gap-2 px-4 py-2">
                    <span className="me-2 rounded bg-foreground px-2 py-1 text-xs font-semibold tracking-wide text-background uppercase">
                        {__('Platform')}
                    </span>
                    <nav
                        className="flex flex-1 gap-1 overflow-x-auto"
                        aria-label={__('Platform navigation')}
                    >
                        {items.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                prefetch
                                className={cn(
                                    'inline-flex min-h-10 items-center gap-2 rounded-md px-3 text-sm whitespace-nowrap hover:bg-accent',
                                    current.startsWith(item.href) && 'bg-accent font-medium',
                                )}
                            >
                                <item.icon className="size-4" aria-hidden />
                                {item.label}
                            </Link>
                        ))}
                    </nav>
                    <Button variant="ghost" size="icon" asChild>
                        <Link href={platformChangelog()} aria-label={__("What's new")}>
                            <Sparkles className="size-4" aria-hidden />
                        </Link>
                    </Button>
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={profile()}>
                            <UserCog className="size-4" aria-hidden />
                            <span className="hidden sm:inline">{operator?.name}</span>
                        </Link>
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={__('Sign out')}
                        onClick={() => router.post(logout.url())}
                    >
                        <LogOut className="size-4" />
                    </Button>
                </div>
            </header>
            <main className="mx-auto max-w-7xl p-4 md:p-6">{children}</main>
        </div>
    );
}
