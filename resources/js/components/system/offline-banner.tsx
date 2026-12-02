import { WifiOff } from 'lucide-react';
import { useSyncExternalStore } from 'react';
import { useTrans } from '@/lib/i18n';

const subscribe = (cb: () => void) => {
    window.addEventListener('online', cb);
    window.addEventListener('offline', cb);
    return () => {
        window.removeEventListener('online', cb);
        window.removeEventListener('offline', cb);
    };
};

/** Shown while the browser is offline. */
export function OfflineBanner() {
    const __ = useTrans();
    const online = useSyncExternalStore(
        subscribe,
        () => navigator.onLine,
        () => true,
    );

    if (online) return null;

    return (
        <div
            role="status"
            className="fixed inset-x-0 top-0 z-50 flex items-center justify-center gap-2 bg-warning px-4 py-1.5 text-sm text-warning-foreground"
        >
            <WifiOff className="size-4" aria-hidden />
            {__('You are offline. Changes will not be saved until the connection returns.')}
        </div>
    );
}
