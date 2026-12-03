import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Clock, Globe, Plus, RefreshCw, Star, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyButton, RelativeTime } from '@/components/foundation/display';
import { EmptyState } from '@/components/foundation/states';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/layout/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/lib/i18n';
import { destroy, primary, store, verify } from '@/routes/domains';

export type TenantDomain = {
    id: string;
    domain: string;
    is_primary: boolean;
    verified_at: string | null;
    last_checked_at: string | null;
    txt_name: string;
    txt_value: string;
};

type Props = { domains: TenantDomain[]; cname_target: string | null };

function DnsRow({
    label,
    type,
    name,
    value,
}: {
    label: string;
    type: string;
    name: string;
    value: string;
}) {
    return (
        <div className="grid gap-1 rounded-md border bg-muted/40 p-3 text-sm sm:grid-cols-[6rem_4rem_1fr]">
            <span className="text-muted-foreground">{label}</span>
            <span className="font-mono">{type}</span>
            <div className="grid min-w-0 gap-1">
                <span className="flex min-w-0 items-center gap-1 font-mono break-all">
                    {name} <CopyButton value={name} />
                </span>
                <span className="flex min-w-0 items-center gap-1 font-mono break-all text-muted-foreground">
                    {value} <CopyButton value={value} />
                </span>
            </div>
        </div>
    );
}

export default function Domains({ domains, cname_target }: Props) {
    const __ = useTrans();
    const { errors } = usePage().props;
    const form = useForm({ domain: '' });
    const [busy, setBusy] = useState<string | null>(null);

    const add = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(store.url(), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    const act = (id: string, run: (done: () => void) => void) => {
        setBusy(id);
        run(() => setBusy(null));
    };

    return (
        <>
            <Head title={__('Domains')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={__('Domains')}
                    description={__(
                        'Serve this workspace on your own domain. Add it, create the DNS records shown, then verify.',
                    )}
                />

                <form onSubmit={add} className="flex flex-col gap-2 sm:flex-row sm:items-end">
                    <div className="grid flex-1 gap-1.5">
                        <Label htmlFor="domain">{__('Domain')}</Label>
                        <Input
                            id="domain"
                            value={form.data.domain}
                            onChange={(e) => form.setData('domain', e.target.value)}
                            placeholder="book.example.com"
                            autoComplete="off"
                            inputMode="url"
                        />
                        <InputError message={form.errors.domain} />
                    </div>
                    <Button
                        type="submit"
                        disabled={form.processing || form.data.domain.trim() === ''}
                    >
                        <Plus className="size-4" />
                        {__('Add domain')}
                    </Button>
                </form>

                {errors.domain && !form.errors.domain && <InputError message={errors.domain} />}

                {domains.length === 0 ? (
                    <EmptyState
                        icon={<Globe className="size-6" />}
                        title={__('No custom domains')}
                        description={__(
                            'The workspace is reachable at its platform address until you add one.',
                        )}
                    />
                ) : (
                    <ul className="flex flex-col gap-4">
                        {domains.map((d) => (
                            <li key={d.id} className="flex flex-col gap-3 rounded-2xl border p-4">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium break-all">{d.domain}</span>
                                    {d.verified_at ? (
                                        <Badge variant="outline" className="gap-1 text-success">
                                            <CheckCircle2 className="size-3.5" aria-hidden />
                                            {__('Verified')}
                                        </Badge>
                                    ) : (
                                        <Badge variant="secondary" className="gap-1">
                                            <Clock className="size-3.5" aria-hidden />
                                            {__('Pending verification')}
                                        </Badge>
                                    )}
                                    {d.is_primary && (
                                        <Badge className="gap-1">
                                            <Star className="size-3.5" aria-hidden />
                                            {__('Primary')}
                                        </Badge>
                                    )}
                                    <div className="ms-auto flex flex-wrap gap-1">
                                        {!d.verified_at && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={busy === d.id}
                                                onClick={() =>
                                                    act(d.id, (done) =>
                                                        router.post(
                                                            verify.url({ domain: d.id }),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                                onFinish: done,
                                                            },
                                                        ),
                                                    )
                                                }
                                            >
                                                <RefreshCw
                                                    className={
                                                        busy === d.id
                                                            ? 'size-4 animate-spin'
                                                            : 'size-4'
                                                    }
                                                />
                                                {__('Verify now')}
                                            </Button>
                                        )}
                                        {d.verified_at && !d.is_primary && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                disabled={busy === d.id}
                                                onClick={() =>
                                                    act(d.id, (done) =>
                                                        router.put(
                                                            primary.url({ domain: d.id }),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                                onFinish: done,
                                                            },
                                                        ),
                                                    )
                                                }
                                            >
                                                <Star className="size-4" />
                                                {__('Make primary')}
                                            </Button>
                                        )}
                                        <ConfirmDialog
                                            trigger={
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    className="text-destructive"
                                                    aria-label={__('Remove :domain', {
                                                        domain: d.domain,
                                                    })}
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            }
                                            title={__('Remove :domain?', { domain: d.domain })}
                                            description={__(
                                                'Links using this domain stop working. The platform address keeps working.',
                                            )}
                                            confirmLabel={__('Remove')}
                                            onConfirm={(close) =>
                                                router.delete(destroy.url({ domain: d.id }), {
                                                    preserveScroll: true,
                                                    onFinish: close,
                                                })
                                            }
                                        />
                                    </div>
                                </div>

                                {!d.verified_at && (
                                    <div className="grid gap-2">
                                        <p className="text-sm text-muted-foreground">
                                            {__(
                                                'Create these records at your DNS provider. Checks also run automatically every hour.',
                                            )}
                                        </p>
                                        <DnsRow
                                            label={__('Ownership')}
                                            type="TXT"
                                            name={d.txt_name}
                                            value={d.txt_value}
                                        />
                                        {cname_target && (
                                            <DnsRow
                                                label={__('Routing')}
                                                type="CNAME"
                                                name={d.domain}
                                                value={cname_target}
                                            />
                                        )}
                                    </div>
                                )}

                                {d.last_checked_at && (
                                    <p className="text-xs text-muted-foreground">
                                        {__('Last checked')}{' '}
                                        <RelativeTime value={d.last_checked_at} />
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
