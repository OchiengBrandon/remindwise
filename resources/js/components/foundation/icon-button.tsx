import { Button } from '@/components/ui/button';
import type { ButtonProps } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';

/** Icon-only button: `label` is required and used for aria-label + tooltip. */
export function IconButton({
    label,
    children,
    variant = 'ghost',
    size = 'icon',
    ...props
}: Omit<ButtonProps, 'aria-label'> & { label: string }) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button variant={variant} size={size} aria-label={label} {...props}>
                    {children}
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
