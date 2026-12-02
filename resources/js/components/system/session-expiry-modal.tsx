import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTrans } from '@/lib/i18n';
import { login } from '@/routes';
import { keepalive } from '@/routes/session';

/** Minutes before expiry when the warning appears. */
export const WARN_BEFORE_MINUTES = 2;

export function expiryState(
    lastActivity: number,
    lifetimeMinutes: number,
    now: number,
): 'active' | 'warning' | 'expired' {
    const expiresAt = lastActivity + lifetimeMinutes * 60_000;
    if (now >= expiresAt) return 'expired';
    return now >= expiresAt - WARN_BEFORE_MINUTES * 60_000 ? 'warning' : 'active';
}

/**
 * Warns before the session (security.session_lifetime) runs out and offers to extend it; after
 * expiry asks the user to sign in again instead of failing on the next click.
 */
export function SessionExpiryModal({ loginUrl = login.url() }: { loginUrl?: string }) {
    const __ = useTrans();
    const { session_lifetime_minutes: lifetime } = usePage().props;
    const [lastActivity, setLastActivity] = useState(() => Date.now());
    const [state, setState] = useState<'active' | 'warning' | 'expired'>('active');

    useEffect(() => router.on('finish', () => setLastActivity(Date.now())), []);

    useEffect(() => {
        if (!lifetime) return;
        const timer = window.setInterval(
            () => setState(expiryState(lastActivity, lifetime, Date.now())),
            15_000,
        );
        return () => window.clearInterval(timer);
    }, [lastActivity, lifetime]);

    if (!lifetime || state === 'active') return null;

    const extend = () =>
        fetch(keepalive.url(), { headers: { Accept: 'application/json' } }).then((r) => {
            if (r.ok) {
                setLastActivity(Date.now());
                setState('active');
            } else {
                setState('expired');
            }
        });

    return (
        <Dialog open onOpenChange={() => undefined}>
            <DialogContent showCloseButton={false}>
                <DialogTitle>
                    {state === 'expired'
                        ? __('Your session has ended')
                        : __('Your session is about to end')}
                </DialogTitle>
                <DialogDescription>
                    {state === 'expired'
                        ? __('For your security you were signed out after a period of inactivity.')
                        : __('You will be signed out soon because of inactivity.')}
                </DialogDescription>
                <DialogFooter>
                    {state === 'expired' ? (
                        <Button onClick={() => window.location.assign(loginUrl)}>
                            {__('Sign in again')}
                        </Button>
                    ) : (
                        <Button onClick={extend}>{__('Stay signed in')}</Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
