import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';

/** Page title (terminology-aware text passed in), description, actions, tabs slot, back link. */
export function PageHeader({
    title,
    description,
    actions,
    tabs,
    back,
}: {
    title: React.ReactNode;
    description?: React.ReactNode;
    actions?: React.ReactNode;
    tabs?: React.ReactNode;
    back?: NonNullable<InertiaLinkProps['href']>;
}) {
    const __ = useTrans();
    return (
        <header className="flex flex-col gap-3">
            <div className="flex flex-wrap items-start gap-3">
                {back && (
                    <Button variant="ghost" size="icon" asChild>
                        <Link href={back} aria-label={__('Back')}>
                            <ArrowLeft className="size-4" />
                        </Link>
                    </Button>
                )}
                <div className="min-w-0 flex-1">
                    <h1 className="truncate font-display text-2xl leading-tight md:text-3xl">
                        {title}
                    </h1>
                    {description && <p className="text-sm text-muted-foreground">{description}</p>}
                </div>
                {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
            </div>
            {tabs}
        </header>
    );
}
