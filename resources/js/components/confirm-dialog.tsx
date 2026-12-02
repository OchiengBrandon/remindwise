import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';

/**
 * Confirmation for destructive actions (spec 18 §3). With `confirmText`, the user must type it
 * (type-to-confirm for bulk/irreversible deletes).
 */
export function ConfirmDialog({
    trigger,
    title,
    description,
    confirmLabel,
    confirmText,
    destructive = true,
    disabled = false,
    onConfirm,
}: {
    trigger: React.ReactNode;
    title: string;
    description?: React.ReactNode;
    confirmLabel: string;
    confirmText?: string;
    destructive?: boolean;
    disabled?: boolean;
    onConfirm: (close: () => void) => void;
}) {
    const __ = useTrans();
    const [open, setOpen] = useState(false);
    const [typed, setTyped] = useState('');
    const matches = confirmText === undefined || typed.trim() === confirmText;

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) setTyped('');
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                {description && <DialogDescription>{description}</DialogDescription>}
                {confirmText !== undefined && (
                    <div className="grid gap-2">
                        <label htmlFor="confirm-text" className="text-sm">
                            {__('Type :text to confirm', { text: confirmText })}
                        </label>
                        <Input
                            id="confirm-text"
                            value={typed}
                            onChange={(e) => setTyped(e.target.value)}
                            autoComplete="off"
                        />
                    </div>
                )}
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">{__('Cancel')}</Button>
                    </DialogClose>
                    <Button
                        variant={destructive ? 'destructive' : 'default'}
                        disabled={disabled || !matches}
                        onClick={() => onConfirm(() => setOpen(false))}
                    >
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
