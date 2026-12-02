import { usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

/** Product logo from platform settings, or the default mark on a gradient tile. */
export function BrandMark({ className }: { className?: string }) {
    const { name, brand } = usePage().props;

    if (brand?.logo) {
        return (
            <img
                src={brand.logo}
                alt={name}
                className={cn('size-9 rounded-xl object-contain', className)}
            />
        );
    }

    return (
        <span
            className={cn(
                'inline-flex size-9 items-center justify-center rounded-xl bg-gradient-to-br from-primary to-primary/70 text-primary-foreground shadow-lg shadow-primary/25',
                className,
            )}
        >
            <AppLogoIcon className="size-[58%] fill-current" />
        </span>
    );
}
