import { router } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { formatLastActive } from '@/components/browser-sessions';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { destroy, destroyAll } from '@/routes/trusted-devices';

export type TrustedDevice = {
    id: string;
    label: string;
    ip_address: string | null;
    last_used_at: string | null;
    expires_at: string;
};

/** Browsers that skip the SMS sign-in code until they expire or are removed here. */
export default function TrustedDevices({
    devices,
    locale,
}: {
    devices: TrustedDevice[];
    locale: string;
}) {
    const __ = useTrans();
    const date = new Intl.DateTimeFormat(locale, { dateStyle: 'medium' });

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title={__('Trusted browsers')}
                description={__(
                    'These browsers can sign in without an SMS code until the date shown. Remove any you do not recognise.',
                )}
            />
            {devices.length === 0 ? (
                <p className="rounded-2xl border border-dashed p-4 text-sm text-muted-foreground">
                    {__('No trusted browsers. Every sign-in asks for an SMS code.')}
                </p>
            ) : (
                <>
                    <ul className="divide-y rounded-2xl border" aria-label={__('Trusted browsers')}>
                        {devices.map((device) => (
                            <li key={device.id} className="flex items-center gap-3 p-3">
                                <ShieldCheck
                                    className="size-5 shrink-0 text-muted-foreground"
                                    aria-hidden
                                />
                                <div className="min-w-0 flex-1 text-sm">
                                    <p className="truncate font-medium">{device.label}</p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {[
                                            device.ip_address,
                                            device.last_used_at &&
                                                formatLastActive(device.last_used_at, locale),
                                            __('until :date', {
                                                date: date.format(new Date(device.expires_at)),
                                            }),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        router.delete(destroy.url(device.id), {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    {__('Remove')}
                                </Button>
                            </li>
                        ))}
                    </ul>
                    <Button
                        variant="outline"
                        onClick={() => router.delete(destroyAll.url(), { preserveScroll: true })}
                    >
                        {__('Remove all')}
                    </Button>
                </>
            )}
        </div>
    );
}
