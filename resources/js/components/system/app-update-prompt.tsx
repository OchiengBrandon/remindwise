import { useEffect, useSyncExternalStore } from 'react';
import { toast } from 'sonner';
import { useTrans } from '@/lib/i18n';
import { applyUpdate, getState, subscribe } from '@/lib/pwa';

const TOAST_ID = 'app-update';

/** Tells the user a new version is ready; it switches only when they choose, so no work is lost. */
export function AppUpdatePrompt() {
    const __ = useTrans();
    const { updateReady } = useSyncExternalStore(subscribe, getState, getState);

    useEffect(() => {
        if (!updateReady) return;
        toast(__('A new version is ready'), {
            id: TOAST_ID,
            description: __(
                'Reload to get the latest changes. Save anything you are typing first.',
            ),
            duration: Infinity,
            action: { label: __('Reload'), onClick: applyUpdate },
        });
    }, [updateReady, __]);

    return null;
}
