import { AlertTriangle, Info, OctagonAlert, RotateCw, ShieldAlert, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { CopyButton } from './display';

/** Original line-art illustration used by empty states (no stock artwork). */
function EmptyIllustration() {
    return (
        <svg
            viewBox="0 0 120 80"
            className="h-20 w-30 text-muted-foreground/60"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.5"
            aria-hidden
        >
            <rect x="18" y="14" width="64" height="48" rx="6" />
            <path d="M18 26h64M30 38h28M30 46h20" strokeLinecap="round" />
            <circle cx="86" cy="52" r="12" className="fill-background" />
            <path d="M94 60l8 8" strokeLinecap="round" />
            <path d="M82 52h8M86 48v8" strokeLinecap="round" />
        </svg>
    );
}

export function EmptyState({
    title,
    description,
    action,
    secondary,
    icon,
    className,
}: {
    title: string;
    description?: string;
    action?: React.ReactNode;
    secondary?: React.ReactNode;
    icon?: React.ReactNode;
    className?: string;
}) {
    return (
        <div
            role="status"
            className={cn(
                'flex flex-col items-center gap-3 rounded-2xl border border-dashed p-10 text-center',
                className,
            )}
        >
            {icon ?? <EmptyIllustration />}
            <h2 className="font-medium">{title}</h2>
            {description && <p className="max-w-sm text-sm text-muted-foreground">{description}</p>}
            {action}
            {secondary && <div className="text-sm">{secondary}</div>}
        </div>
    );
}

export function ErrorState({
    title,
    message,
    errorId,
    onRetry,
    className,
}: {
    title?: string;
    message?: string;
    errorId?: string;
    onRetry?: () => void;
    className?: string;
}) {
    const __ = useTrans();
    return (
        <div
            role="alert"
            className={cn(
                'flex flex-col items-center gap-3 rounded-2xl border border-destructive/30 bg-destructive/5 p-8 text-center',
                className,
            )}
        >
            <OctagonAlert className="size-8 text-destructive" aria-hidden />
            <h2 className="font-medium">{title ?? __('Something went wrong')}</h2>
            <p className="max-w-sm text-sm text-muted-foreground">
                {message ?? __('We could not load this. Please try again.')}
            </p>
            <div className="flex items-center gap-2">
                {onRetry && (
                    <Button variant="outline" size="sm" onClick={onRetry}>
                        <RotateCw className="size-4" aria-hidden />
                        {__('Retry')}
                    </Button>
                )}
                {errorId && (
                    <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                        {__('Error id: :id', { id: errorId })}
                        <CopyButton value={errorId} label={__('Copy error id')} />
                    </span>
                )}
            </div>
        </div>
    );
}

/** Permission-denied view (spec 23 §9). */
export function ForbiddenState({ message }: { message?: string }) {
    const __ = useTrans();
    return (
        <EmptyState
            icon={<ShieldAlert className="size-10 text-muted-foreground" aria-hidden />}
            title={__('You do not have access to this')}
            description={message ?? __('Ask a workspace administrator for permission.')}
        />
    );
}

type BannerTone = 'info' | 'warning' | 'danger';

/** Page-level notice (low credit, messaging paused…), optionally dismissible. */
export function Banner({
    tone = 'info',
    title,
    children,
    action,
    dismissible = false,
}: {
    tone?: BannerTone;
    title?: string;
    children?: React.ReactNode;
    action?: React.ReactNode;
    dismissible?: boolean;
}) {
    const __ = useTrans();
    const [hidden, setHidden] = useState(false);
    if (hidden) return null;
    const styles: Record<BannerTone, string> = {
        info: 'border-info/40 bg-info/10',
        warning: 'border-warning/50 bg-warning/15',
        danger: 'border-destructive/40 bg-destructive/10',
    };
    const Icon = tone === 'info' ? Info : tone === 'warning' ? AlertTriangle : OctagonAlert;

    return (
        <div
            role={tone === 'danger' ? 'alert' : 'status'}
            className={cn('flex items-start gap-3 rounded-2xl border p-3 text-sm', styles[tone])}
        >
            <Icon className="mt-0.5 size-4 shrink-0" aria-hidden />
            <div className="min-w-0 flex-1">
                {title && <p className="font-medium">{title}</p>}
                {children && <div className="text-muted-foreground">{children}</div>}
            </div>
            {action}
            {dismissible && (
                <button
                    type="button"
                    className="rounded p-0.5 text-muted-foreground hover:text-foreground"
                    aria-label={__('Dismiss')}
                    onClick={() => setHidden(true)}
                >
                    <X className="size-4" />
                </button>
            )}
        </div>
    );
}

/** Skeletons shaped like the final layout (no layout shift). */
export const Skeletons = {
    Text: ({ lines = 3 }: { lines?: number }) => (
        <div className="grid gap-2" aria-hidden>
            {Array.from({ length: lines }, (_, i) => (
                <Skeleton key={i} className={cn('h-3', i === lines - 1 ? 'w-2/3' : 'w-full')} />
            ))}
        </div>
    ),
    Avatar: () => <Skeleton className="size-8 rounded-full" aria-hidden />,
    TableRows: ({ rows = 5, columns = 4 }: { rows?: number; columns?: number }) => (
        <div className="grid gap-2" aria-hidden>
            {Array.from({ length: rows }, (_, r) => (
                <div
                    key={r}
                    className="grid gap-3"
                    style={{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }}
                >
                    {Array.from({ length: columns }, (_, c) => (
                        <Skeleton key={c} className="h-4" />
                    ))}
                </div>
            ))}
        </div>
    ),
    Card: () => (
        <div className="grid gap-3 rounded-2xl border p-4" aria-hidden>
            <Skeleton className="h-4 w-1/3" />
            <Skeleton className="h-8 w-1/2" />
            <Skeleton className="h-3 w-full" />
        </div>
    ),
    Chart: () => <Skeleton className="h-48 w-full" aria-hidden />,
};
