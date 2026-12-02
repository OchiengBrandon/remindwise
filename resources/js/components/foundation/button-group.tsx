import { ChevronDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { ButtonProps } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** Visually joined buttons. */
export function ButtonGroup({
    className,
    children,
    label,
}: {
    className?: string;
    children: React.ReactNode;
    label?: string;
}) {
    return (
        <div
            role="group"
            aria-label={label}
            className={cn(
                'inline-flex [&>*:not(:first-child)]:rounded-s-none [&>*:not(:first-child)]:border-s-0 [&>*:not(:last-child)]:rounded-e-none',
                className,
            )}
        >
            {children}
        </div>
    );
}

export type SplitAction = {
    label: string;
    onSelect: () => void;
    icon?: React.ReactNode;
    destructive?: boolean;
    disabled?: boolean;
};

/** Primary action + dropdown of secondary actions. */
export function SplitButton({
    actions,
    variant = 'default',
    size,
    ...props
}: ButtonProps & { actions: SplitAction[] }) {
    const __ = useTrans();
    return (
        <ButtonGroup>
            <Button variant={variant} size={size} {...props} />
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant={variant}
                        size={size === 'icon' ? 'icon' : size}
                        className="px-2"
                        aria-label={__('More actions')}
                        disabled={props.disabled}
                    >
                        <ChevronDown className="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {actions.map((action) => (
                        <DropdownMenuItem
                            key={action.label}
                            onSelect={action.onSelect}
                            disabled={action.disabled}
                            variant={action.destructive ? 'destructive' : 'default'}
                        >
                            {action.icon}
                            {action.label}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
        </ButtonGroup>
    );
}
