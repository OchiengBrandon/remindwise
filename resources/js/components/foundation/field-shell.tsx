import { CircleHelp } from 'lucide-react';
import { Label } from '@/components/ui/label';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

/** Label + help tooltip + description + error wrapper shared by every field component. */
export function FieldShell({
    id,
    label,
    required,
    help,
    description,
    error,
    className,
    children,
}: {
    id: string;
    label?: React.ReactNode;
    required?: boolean;
    help?: string;
    description?: React.ReactNode;
    error?: string;
    className?: string;
    children: React.ReactNode;
}) {
    return (
        <div className={cn('grid gap-1.5', className)}>
            {label && (
                <div className="flex items-center gap-1">
                    <Label htmlFor={id}>
                        {label}
                        {required && (
                            <span className="text-destructive" aria-hidden>
                                {' '}
                                *
                            </span>
                        )}
                    </Label>
                    {help && (
                        <Tooltip>
                            <TooltipTrigger
                                type="button"
                                className="text-muted-foreground"
                                aria-label={help}
                            >
                                <CircleHelp className="size-3.5" />
                            </TooltipTrigger>
                            <TooltipContent className="max-w-64">{help}</TooltipContent>
                        </Tooltip>
                    )}
                </div>
            )}
            {children}
            {description && !error && (
                <p id={`${id}-description`} className="text-xs text-muted-foreground">
                    {description}
                </p>
            )}
            {error && (
                <p id={`${id}-error`} role="alert" className="text-xs text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

export function describedBy(
    id: string,
    error?: string,
    description?: React.ReactNode,
): string | undefined {
    if (error) return `${id}-error`;
    return description ? `${id}-description` : undefined;
}
