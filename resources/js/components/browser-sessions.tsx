import { Form, router } from '@inertiajs/react';
import { Monitor, Smartphone } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Badge } from '@/components/ui/badge';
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
import { Label } from '@/components/ui/label';
import { useTrans } from '@/lib/i18n';
import { destroy, destroyOthers } from '@/routes/browser-sessions';

export type BrowserSession = {
    id: string;
    ip_address: string | null;
    browser: string;
    platform: string;
    is_mobile: boolean;
    is_current: boolean;
    last_active_at: string;
};

export function formatLastActive(iso: string, locale: string, now: Date = new Date()): string {
    const seconds = Math.round((new Date(iso).getTime() - now.getTime()) / 1000);
    const formatter = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    const steps: [Intl.RelativeTimeFormatUnit, number][] = [
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];

    for (const [unit, size] of steps) {
        if (Math.abs(seconds) >= size) {
            return formatter.format(Math.round(seconds / size), unit);
        }
    }

    return formatter.format(0, 'second');
}

export default function BrowserSessions({
    sessions,
    locale,
}: {
    sessions: BrowserSession[];
    locale: string;
}) {
    const __ = useTrans();
    const [revoking, setRevoking] = useState<string | null>(null);
    const others = sessions.filter((session) => !session.is_current).length;

    const revoke = (id: string) => {
        setRevoking(id);
        router.delete(destroy.url(id), { preserveScroll: true, onFinish: () => setRevoking(null) });
    };

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title={__('Browser sessions')}
                description={__(
                    'Devices currently signed in to your account. End any session you do not recognise.',
                )}
            />

            <ul className="divide-y rounded-2xl border" aria-label={__('Browser sessions')}>
                {sessions.map((session) => {
                    const Icon = session.is_mobile ? Smartphone : Monitor;

                    return (
                        <li key={session.id} className="flex items-center gap-3 p-3">
                            <Icon className="size-5 shrink-0 text-muted-foreground" aria-hidden />
                            <div className="min-w-0 flex-1 text-sm">
                                <p className="truncate font-medium">
                                    {session.platform} · {session.browser}
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    {session.ip_address ?? __('Unknown IP')} ·{' '}
                                    <time
                                        dateTime={session.last_active_at}
                                        title={session.last_active_at}
                                    >
                                        {formatLastActive(session.last_active_at, locale)}
                                    </time>
                                </p>
                            </div>
                            {session.is_current ? (
                                <Badge variant="secondary">{__('This device')}</Badge>
                            ) : (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    disabled={revoking === session.id}
                                    onClick={() => revoke(session.id)}
                                >
                                    {__('End session')}
                                </Button>
                            )}
                        </li>
                    );
                })}
            </ul>

            {others > 0 && (
                <Dialog>
                    <DialogTrigger asChild>
                        <Button variant="outline">{__('Log out other devices')}</Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>{__('Log out other devices')}</DialogTitle>
                        <DialogDescription>
                            {__(
                                'Enter your password to confirm you want to sign out of all other devices.',
                            )}
                        </DialogDescription>
                        <Form
                            {...destroyOthers.form()}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="space-y-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="sessions-password">{__('Password')}</Label>
                                        <PasswordInput
                                            id="sessions-password"
                                            name="password"
                                            autoComplete="current-password"
                                        />
                                        <InputError message={errors.password} />
                                    </div>
                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button variant="secondary" type="button">
                                                {__('Cancel')}
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            {__('Log out other devices')}
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}
        </div>
    );
}
