import type { LucideIcon } from 'lucide-react';
import {
    CalendarDays,
    FileInput,
    Globe,
    Hash,
    Plug,
    Send,
    Sheet,
    Stethoscope,
    Users,
    Wallet,
    Webhook,
} from 'lucide-react';
import { cn } from '@/lib/utils';

const ICONS: Record<string, LucideIcon> = {
    globe: Globe,
    slack: Hash,
    teams: Users,
    telegram: Send,
    calendar: CalendarDays,
    wallet: Wallet,
    webhook: Webhook,
    sheet: Sheet,
    file: FileInput,
    clinical: Stethoscope,
};

const TONES: Record<string, string> = {
    calendar: 'bg-sky-500/10 text-sky-600 dark:text-sky-300',
    payments: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-300',
    productivity: 'bg-violet-500/10 text-violet-600 dark:text-violet-300',
    webhooks: 'bg-amber-500/10 text-amber-600 dark:text-amber-300',
    data_import: 'bg-orange-500/10 text-orange-600 dark:text-orange-300',
    clinical: 'bg-rose-500/10 text-rose-600 dark:text-rose-300',
};

export function IntegrationIcon({
    icon,
    category,
    className,
}: {
    icon: string;
    category: string;
    className?: string;
}) {
    const Icon = ICONS[icon] ?? Plug;

    return (
        <span
            className={cn(
                'flex size-10 shrink-0 items-center justify-center rounded-xl',
                TONES[category] ?? 'bg-muted text-muted-foreground',
                className,
            )}
        >
            <Icon className="size-5" />
        </span>
    );
}

export function statusVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'connected') return 'default';
    if (status === 'error') return 'destructive';
    if (status === 'pending_auth') return 'outline';
    return 'secondary';
}
