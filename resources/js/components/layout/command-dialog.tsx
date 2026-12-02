import { Command } from '@/components/ui/command';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';

/** cmdk inside a dialog (focus trap, ESC). Filtering is done by cmdk on item values. */
export function CommandDialog({
    open,
    onOpenChange,
    title,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    children: React.ReactNode;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="overflow-hidden p-0 sm:max-w-xl" showCloseButton={false}>
                <DialogTitle className="sr-only">{title}</DialogTitle>
                <DialogDescription className="sr-only">{title}</DialogDescription>
                <Command className="[&_[cmdk-input-wrapper]]:h-12">{children}</Command>
            </DialogContent>
        </Dialog>
    );
}
