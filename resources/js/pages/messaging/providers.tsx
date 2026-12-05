import { Head, router, useForm } from '@inertiajs/react';
import { Activity, Plus, Send, Star } from 'lucide-react';
import { useState } from 'react';
import { CopyButton } from '@/components/foundation/display';
import { EmptyState } from '@/components/foundation/states';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/layout/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';
import { deliveryReports, sendTest, store, test, update } from '@/routes/providers';

type Driver = {
    key: string;
    fields: { key: string; label: string; secret: boolean }[];
    config: Record<string, unknown>;
};
type Provider = {
    id: string;
    driver_key: string;
    name: string;
    default_sender_id: string | null;
    is_active: boolean;
    is_default: boolean;
    health_status: string;
    config: Record<string, unknown>;
    credentials_set: string[];
    last_balance: { amount: string } | null;
    last_balance_at: string | null;
    dlr_url: string;
    last_dlr_at: string | null;
    last_inbound_at: string | null;
    awaiting_reports: number;
    waits_for_reports: boolean;
    inbound_url: string;
};

export default function Providers({
    providers,
    drivers,
}: {
    providers: Provider[];
    drivers: Driver[];
}) {
    const __ = useTrans();
    const [editing, setEditing] = useState<Provider | 'new' | null>(null);
    const [testing, setTesting] = useState<Provider | null>(null);

    return (
        <>
            <Head title={__('SMS providers')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('SMS providers')}
                    description={__(
                        'Connect your SMS account. The default provider sends every message.',
                    )}
                    actions={
                        <Button size="sm" onClick={() => setEditing('new')}>
                            <Plus className="size-4" />
                            {__('Add provider')}
                        </Button>
                    }
                />
                {providers.length === 0 ? (
                    <EmptyState
                        title={__('No SMS provider yet')}
                        description={__(
                            'Add Onfon (or the log driver for training) to start sending.',
                        )}
                        action={
                            <Button onClick={() => setEditing('new')}>{__('Add provider')}</Button>
                        }
                    />
                ) : (
                    <ul className="grid gap-3">
                        {providers.map((p) => (
                            <li key={p.id} className="flex flex-col gap-3 rounded-2xl border p-4">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium">{p.name}</span>
                                    <Badge variant="outline">{p.driver_key}</Badge>
                                    {p.is_default && (
                                        <Badge className="gap-1">
                                            <Star className="size-3" />
                                            {__('Default')}
                                        </Badge>
                                    )}
                                    {!p.is_active && (
                                        <Badge variant="secondary">{__('Inactive')}</Badge>
                                    )}
                                    <Badge
                                        variant={
                                            p.health_status === 'healthy'
                                                ? 'outline'
                                                : 'destructive'
                                        }
                                    >
                                        {__(`health.${p.health_status}`)}
                                    </Badge>
                                    <div className="ms-auto flex flex-wrap gap-1">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    test.url({ provider: p.id }),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Activity className="size-4" />
                                            {__('Test & balance')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setTesting(p)}
                                        >
                                            <Send className="size-4" />
                                            {__('Send test SMS')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => setEditing(p)}
                                        >
                                            {__('Edit')}
                                        </Button>
                                    </div>
                                </div>
                                <dl className="grid gap-1 text-sm sm:grid-cols-[10rem_1fr]">
                                    <dt className="text-muted-foreground">{__('Sender ID')}</dt>
                                    <dd>{p.default_sender_id ?? '—'}</dd>
                                    <dt className="text-muted-foreground">{__('Balance')}</dt>
                                    <dd>
                                        {p.last_balance
                                            ? `${p.last_balance.amount} (${new Date(p.last_balance_at ?? '').toLocaleString()})`
                                            : '—'}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        {__('Delivery report URL')}
                                    </dt>
                                    <dd className="flex min-w-0 items-center gap-1 font-mono text-xs break-all">
                                        {p.dlr_url} <CopyButton value={p.dlr_url} />
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        {__('Last delivery report')}
                                    </dt>
                                    <dd className="text-xs">
                                        {p.last_dlr_at
                                            ? new Date(p.last_dlr_at).toLocaleString()
                                            : __('Never received')}
                                        {p.awaiting_reports > 0 && (
                                            <span className="mt-1 block rounded-md bg-amber-500/10 px-2 py-1 text-amber-700 dark:text-amber-300">
                                                {__(
                                                    ':count messages are still waiting for a delivery report. Ask the provider to set the delivery report URL above on your account, or switch off "Wait for delivery reports" below if they cannot.',
                                                    { count: p.awaiting_reports },
                                                )}
                                            </span>
                                        )}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        <label htmlFor={`dlr-${p.id}`}>
                                            {__('Wait for delivery reports')}
                                        </label>
                                    </dt>
                                    <dd className="flex items-start gap-2 text-xs">
                                        <Switch
                                            id={`dlr-${p.id}`}
                                            checked={p.waits_for_reports}
                                            onCheckedChange={(enabled) =>
                                                router.put(
                                                    deliveryReports.url({ provider: p.id }),
                                                    { enabled },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        />
                                        <span className="text-muted-foreground">
                                            {p.waits_for_reports
                                                ? __(
                                                      'On: messages show Delivered when the provider reports it.',
                                                  )
                                                : __(
                                                      'Off: messages the provider accepts show as Sent. Use this when the provider cannot send delivery reports.',
                                                  )}
                                        </span>
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        {__('Replies URL (inbox)')}
                                    </dt>
                                    <dd className="flex min-w-0 items-center gap-1 font-mono text-xs break-all">
                                        {p.inbound_url} <CopyButton value={p.inbound_url} />
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        {__('Last reply received')}
                                    </dt>
                                    <dd className="text-xs">
                                        {p.last_inbound_at
                                            ? new Date(p.last_inbound_at).toLocaleString()
                                            : __('Never received')}
                                    </dd>
                                </dl>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <Sheet open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>
                            {editing === 'new' ? __('Add provider') : __('Edit provider')}
                        </SheetTitle>
                    </SheetHeader>
                    {editing !== null && (
                        <ProviderForm
                            key={editing === 'new' ? 'new' : editing.id}
                            provider={editing === 'new' ? null : editing}
                            drivers={drivers}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
            <Sheet open={testing !== null} onOpenChange={(o) => !o && setTesting(null)}>
                <SheetContent className="w-full sm:max-w-md">
                    <SheetHeader>
                        <SheetTitle>{__('Send test SMS')}</SheetTitle>
                    </SheetHeader>
                    {testing && <TestForm provider={testing} onDone={() => setTesting(null)} />}
                </SheetContent>
            </Sheet>
        </>
    );
}

function ProviderForm({
    provider,
    drivers,
    onDone,
}: {
    provider: Provider | null;
    drivers: Driver[];
    onDone: () => void;
}) {
    const __ = useTrans();
    const form = useForm({
        driver_key: provider?.driver_key ?? drivers[0]?.key ?? '',
        name: provider?.name ?? '',
        default_sender_id: provider?.default_sender_id ?? '',
        credentials: {} as Record<string, string>,
        config: JSON.stringify(provider?.config ?? drivers[0]?.config ?? {}, null, 2),
        is_active: provider?.is_active ?? true,
        is_default: provider?.is_default ?? true,
    });
    const driver = drivers.find((d) => d.key === form.data.driver_key);
    const [configError, setConfigError] = useState<string | null>(null);
    const e = form.errors as Record<string, string | undefined>;

    return (
        <form
            className="grid gap-4 px-4 pb-6"
            onSubmit={(ev) => {
                ev.preventDefault();
                let config: unknown;
                try {
                    config = JSON.parse(form.data.config);
                } catch {
                    setConfigError(__('Not valid JSON yet.'));
                    return;
                }
                form.transform((d) => ({
                    ...d,
                    config,
                    default_sender_id: d.default_sender_id || null,
                }));
                if (provider)
                    form.put(update.url({ provider: provider.id }), { onSuccess: onDone });
                else form.post(store.url(), { onSuccess: onDone });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="pr-driver">{__('Driver')}</Label>
                <Select
                    value={form.data.driver_key}
                    disabled={!!provider}
                    onValueChange={(v) =>
                        form.setData((d) => ({
                            ...d,
                            driver_key: v,
                            config: JSON.stringify(
                                drivers.find((x) => x.key === v)?.config ?? {},
                                null,
                                2,
                            ),
                        }))
                    }
                >
                    <SelectTrigger id="pr-driver">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {drivers.map((d) => (
                            <SelectItem key={d.key} value={d.key}>
                                {__(`driver.${d.key}`)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="pr-name">{__('Name')}</Label>
                <Input
                    id="pr-name"
                    required
                    value={form.data.name}
                    onChange={(x) => form.setData('name', x.target.value)}
                />
                <InputError message={e.name} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="pr-sender">{__('Sender ID')}</Label>
                <Input
                    id="pr-sender"
                    maxLength={11}
                    value={form.data.default_sender_id}
                    onChange={(x) => form.setData('default_sender_id', x.target.value)}
                />
                <InputError message={e.default_sender_id} />
            </div>
            {driver?.fields.map((f) => (
                <div key={f.key} className="grid gap-1.5">
                    <Label htmlFor={`pr-${f.key}`}>{f.label}</Label>
                    <Input
                        id={`pr-${f.key}`}
                        type={f.secret ? 'password' : 'text'}
                        autoComplete="off"
                        placeholder={
                            provider?.credentials_set.includes(f.key)
                                ? __('Saved — type to replace')
                                : ''
                        }
                        value={form.data.credentials[f.key] ?? ''}
                        onChange={(x) =>
                            form.setData('credentials', {
                                ...form.data.credentials,
                                [f.key]: x.target.value,
                            })
                        }
                    />
                </div>
            ))}
            <div className="grid gap-1.5">
                <Label htmlFor="pr-config">{__('Advanced configuration')}</Label>
                <Textarea
                    id="pr-config"
                    rows={8}
                    className="font-mono text-xs"
                    value={form.data.config}
                    onChange={(x) => form.setData('config', x.target.value)}
                />
                <InputError message={configError ?? e.config} />
            </div>
            <label className="flex items-center gap-2 text-sm">
                <Switch
                    checked={form.data.is_active}
                    onCheckedChange={(v) => form.setData('is_active', v)}
                />
                {__('Active')}
            </label>
            <label className="flex items-center gap-2 text-sm">
                <Switch
                    checked={form.data.is_default}
                    onCheckedChange={(v) => form.setData('is_default', v)}
                />
                {__('Default provider')}
            </label>
            <Button type="submit" disabled={form.processing}>
                {__('Save')}
            </Button>
        </form>
    );
}

function TestForm({ provider, onDone }: { provider: Provider; onDone: () => void }) {
    const __ = useTrans();
    const form = useForm({ to: '', text: __('Test message') });
    return (
        <form
            className="grid gap-4 px-4 pb-6"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(sendTest.url({ provider: provider.id }), {
                    preserveScroll: true,
                    onSuccess: onDone,
                });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="t-to">{__('Phone')}</Label>
                <Input
                    id="t-to"
                    type="tel"
                    required
                    value={form.data.to}
                    onChange={(x) => form.setData('to', x.target.value)}
                />
                <InputError message={form.errors.to} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="t-text">{__('Message')}</Label>
                <Textarea
                    id="t-text"
                    rows={3}
                    value={form.data.text}
                    onChange={(x) => form.setData('text', x.target.value)}
                />
            </div>
            <Button type="submit" disabled={form.processing}>
                {__('Send')}
            </Button>
        </form>
    );
}
