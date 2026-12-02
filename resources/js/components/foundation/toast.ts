import { toast } from 'sonner';

/** Toast helpers: success/error/info, promise toasts, and undo actions (spec 23 §1). */
export const notify = {
    success: (message: string) => toast.success(message),
    error: (message: string) => toast.error(message),
    info: (message: string) => toast.info(message),
    promise: <T>(
        promise: Promise<T>,
        messages: { loading: string; success: string; error: string },
    ) => toast.promise(promise, messages),
    undoable: (message: string, undoLabel: string, onUndo: () => void) =>
        toast(message, { action: { label: undoLabel, onClick: onUndo } }),
};
