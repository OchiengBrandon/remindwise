import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    AtSign,
    CheckCircle2,
    CircleAlert,
    CircleHelp,
    Globe,
    Mail,
    Plus,
    RefreshCw,
    Send,
    Server,
    Star,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyButton } from '@/components/foundation/display';
import { EmptyState } from '@/components/foundation/states';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/layout/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import domainsRoutes from '@/routes/email/domains';
import identitiesRoutes from '@/routes/email/identities';
import providersRoutes from '@/routes/email/providers';

type ConfigField = {
    key: string;
    label: string;
    type: 'text' | 'number' | 'select' | 'bool';
    options?: string[];
};
type Driver = {
    key: string;
    fields: { key: string; label: string; secret: boolean }[];
    config_fields: ConfigField[];
    config: Record<string, unknown>;
};
type Provider = {
    id: string;
    driver_key: string;
    name: string;
    is_active: boolean;
    is_default: boolean;
    health_status: string;
    config: Record<string, unknown>;
    credentials_set: string[];
    health_checked_at: string | null;
};
type DnsRecord = { type: string; host: string; value: string; purpose: string; status: string };
type Domain = {
    id: string;
    domain: string;
    provider_id: string | null;
    spf_status: string;
    dkim_status: string;
    dmarc_status: string;
    return_path_status: string;
    mx_status: string;
    records: DnsRecord[];
    last_checked_at: string | null;
    verified_at: string | null;
};
type Identity = {
    id: string;
    domain_id: string;
    branch_id: string | null;
    from_name: string;
    from_email: string;
    reply_to: string | null;
    is_default: boolean;
    signature_html: string | null;
    categories_allowed: string[];
};
type Props = {
    providers: Provider[];
    drivers: Driver[];
    domains: Domain[];
    identities: Identity[];
    branches: { id: string; name: string }[];
    categories: string[];
};

type ConfigValue = string | number | boolean | null;
type ProviderFormData = {
    driver_key: string;
    name: string;
    credentials: Record<string, string>;
    config: Record<string, ConfigValue>;
    is_active: boolean;
    is_default: boolean;
};

/** Keeps only the scalar config values a form field can hold. */
function toConfig(raw: Record<string, unknown>): Record<string, ConfigValue> {
    const out: Record<string, ConfigValue> = {};
    for (const [key, value] of Object.entries(raw)) {
        if (
            value === null ||
            typeof value === 'string' ||
            typeof value === 'number' ||
            typeof value === 'boolean'
        )
            out[key] = value;
    }
    return out;
}

const TAB_KEY = 'rw.email.tab';

function readTab(): string {
    try {
        return window.localStorage.getItem(TAB_KEY) ?? 'providers';
    } catch {
        return 'providers';
    }
}

/** Email setup (spec 07 §9): providers, sending domains with the DNS check, sender addresses. */
export default function EmailSetup(props: Props) {
    const __ = useTrans();
    const [tab, setTab] = useState(readTab);
    const changeTab = (value: string) => {
        setTab(value);
        try {
            window.localStorage.setItem(TAB_KEY, value);
        } catch {
            // Storage unavailable: the tab just isn't remembered.
        }
    };
    const steps = [
        props.providers.some((p) => p.is_active),
        props.domains.some((d) => d.verified_at !== null),
        props.identities.length > 0,
    ];

    return (
        <>
            <Head title={__('Email')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Email')}
                    description={__(
                        'Connect an email service, prove you own your domain, and choose the addresses you send from.',
                    )}
                />
                <ol className="grid gap-3 sm:grid-cols-3">
                    {[__('Connect a provider'), __('Verify your domain'), __('Add a sender')].map(
                        (label, i) => (
                            <li
                                key={label}
                                className={cn(
                                    'flex items-center gap-3 rounded-2xl p-4 text-sm',
                                    steps[i]
                                        ? 'bg-primary text-primary-foreground'
                                        : 'border border-border/70 bg-card dark:border-transparent',
                                )}
                            >
                                <span
                                    className={cn(
                                        'flex size-9 shrink-0 items-center justify-center rounded-full font-display text-base',
                                        steps[i]
                                            ? 'bg-primary-foreground text-primary'
                                            : 'bg-muted',
                                    )}
                                >
                                    {steps[i] ? <CheckCircle2 className="size-4" /> : i + 1}
                                </span>
                                <span className="font-medium">{label}</span>
                            </li>
                        ),
                    )}
                </ol>
                <Tabs value={tab} onValueChange={changeTab}>
                    <TabsList>
                        <TabsTrigger value="providers">
                            <Server className="size-4" />
                            {__('Providers')}
                        </TabsTrigger>
                        <TabsTrigger value="domains">
                            <Globe className="size-4" />
                            {__('Domains')}
                        </TabsTrigger>
                        <TabsTrigger value="identities">
                            <AtSign className="size-4" />
                            {__('Senders')}
                        </TabsTrigger>
                    </TabsList>
                    <TabsContent value="providers" className="mt-4">
                        <ProvidersTab providers={props.providers} drivers={props.drivers} />
                    </TabsContent>
                    <TabsContent value="domains" className="mt-4">
                        <DomainsTab domains={props.domains} providers={props.providers} />
                    </TabsContent>
                    <TabsContent value="identities" className="mt-4">
                        <IdentitiesTab
                            identities={props.identities}
                            domains={props.domains}
                            branches={props.branches}
                            categories={props.categories}
                        />
                    </TabsContent>
                </Tabs>
            </div>
        </>
    );
}

function ProvidersTab({ providers, drivers }: { providers: Provider[]; drivers: Driver[] }) {
    const __ = useTrans();
    const [editing, setEditing] = useState<Provider | 'new' | null>(null);
    const [testing, setTesting] = useState<Provider | null>(null);

    return (
        <div className="grid gap-3">
            <div className="flex justify-end">
                <Button size="sm" onClick={() => setEditing('new')}>
                    <Plus className="size-4" />
                    {__('Add provider')}
                </Button>
            </div>
            {providers.length === 0 ? (
                <EmptyState
                    icon={<Mail className="size-6" />}
                    title={__('No email provider yet')}
                    description={__(
                        'Use your own mail server (SMTP) or a service such as Postmark, Mailgun, Resend, SendGrid or Amazon SES.',
                    )}
                    action={<Button onClick={() => setEditing('new')}>{__('Add provider')}</Button>}
                />
            ) : (
                <ul className="grid gap-3">
                    {providers.map((p) => (
                        <li
                            key={p.id}
                            className="flex flex-wrap items-center gap-2 rounded-2xl border border-border/70 bg-card p-4 dark:border-transparent"
                        >
                            <span className="flex size-10 items-center justify-center rounded-full bg-accent">
                                <Server className="size-4" />
                            </span>
                            <div className="min-w-0">
                                <p className="truncate font-medium">{p.name}</p>
                                <p className="text-xs text-muted-foreground">
                                    {__(`email_driver.${p.driver_key}`)}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-1">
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
                                        p.health_status === 'healthy' ? 'outline' : 'destructive'
                                    }
                                >
                                    {__(`health.${p.health_status}`)}
                                </Badge>
                            </div>
                            <div className="ms-auto flex flex-wrap gap-1">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            providersRoutes.test.url({ provider: p.id }),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Activity className="size-4" />
                                    {__('Test connection')}
                                </Button>
                                <Button size="sm" variant="outline" onClick={() => setTesting(p)}>
                                    <Send className="size-4" />
                                    {__('Send test email')}
                                </Button>
                                <Button size="sm" variant="ghost" onClick={() => setEditing(p)}>
                                    {__('Edit')}
                                </Button>
                                <ConfirmDialog
                                    trigger={
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={__('Remove')}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    }
                                    title={__('Remove :name?', { name: p.name })}
                                    description={__(
                                        'Emails waiting to go out will use your default provider instead.',
                                    )}
                                    confirmLabel={__('Remove')}
                                    destructive
                                    onConfirm={(close) =>
                                        router.delete(
                                            providersRoutes.destroy.url({ provider: p.id }),
                                            { preserveScroll: true, onFinish: close },
                                        )
                                    }
                                />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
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
                        <SheetTitle>{__('Send test email')}</SheetTitle>
                    </SheetHeader>
                    {testing && (
                        <TestEmailForm provider={testing} onDone={() => setTesting(null)} />
                    )}
                </SheetContent>
            </Sheet>
        </div>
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
    const first = drivers[0];
    const form = useForm<ProviderFormData>({
        driver_key: provider?.driver_key ?? first?.key ?? '',
        name: provider?.name ?? '',
        credentials: {},
        config: toConfig({ ...(first?.config ?? {}), ...(provider?.config ?? {}) }),
        is_active: provider?.is_active ?? true,
        is_default: provider?.is_default ?? true,
    });
    const driver = drivers.find((d) => d.key === form.data.driver_key);
    const e = form.errors as Record<string, string | undefined>;
    const setConfig = (key: string, value: ConfigValue) =>
        form.setData('config', { ...form.data.config, [key]: value });

    return (
        <form
            className="grid gap-4 px-4 pb-6"
            onSubmit={(ev) => {
                ev.preventDefault();
                if (provider)
                    form.put(providersRoutes.update.url({ provider: provider.id }), {
                        onSuccess: onDone,
                    });
                else form.post(providersRoutes.store.url(), { onSuccess: onDone });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="ep-driver">{__('Service')}</Label>
                <Select
                    value={form.data.driver_key}
                    disabled={!!provider}
                    onValueChange={(v) =>
                        form.setData((d) => ({
                            ...d,
                            driver_key: v,
                            config: toConfig(drivers.find((x) => x.key === v)?.config ?? {}),
                        }))
                    }
                >
                    <SelectTrigger id="ep-driver">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {drivers.map((d) => (
                            <SelectItem key={d.key} value={d.key}>
                                {__(`email_driver.${d.key}`)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ep-name">{__('Name')}</Label>
                <Input
                    id="ep-name"
                    required
                    maxLength={100}
                    value={form.data.name}
                    onChange={(x) => form.setData('name', x.target.value)}
                />
                <InputError message={e.name} />
            </div>
            {driver?.fields.map((f) => (
                <div key={f.key} className="grid gap-1.5">
                    <Label htmlFor={`ep-${f.key}`}>{__(f.label)}</Label>
                    <Input
                        id={`ep-${f.key}`}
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
                    <InputError message={e[`credentials.${f.key}`]} />
                </div>
            ))}
            {driver?.config_fields.map((f) => {
                const value = form.data.config[f.key];
                const id = `ep-c-${f.key}`;
                if (f.type === 'bool') {
                    return (
                        <label key={f.key} className="flex items-center gap-2 text-sm">
                            <Switch
                                checked={value === true}
                                onCheckedChange={(v) => setConfig(f.key, v)}
                            />
                            {__(f.label)}
                        </label>
                    );
                }
                return (
                    <div key={f.key} className="grid gap-1.5">
                        <Label htmlFor={id}>{__(f.label)}</Label>
                        {f.type === 'select' ? (
                            <Select
                                value={typeof value === 'string' ? value : ''}
                                onValueChange={(v) => setConfig(f.key, v)}
                            >
                                <SelectTrigger id={id}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {(f.options ?? []).map((o) => (
                                        <SelectItem key={o} value={o}>
                                            {o}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        ) : (
                            <Input
                                id={id}
                                type={f.type === 'number' ? 'number' : 'text'}
                                value={value === null || value === undefined ? '' : String(value)}
                                onChange={(x) =>
                                    setConfig(
                                        f.key,
                                        f.type === 'number'
                                            ? x.target.value === ''
                                                ? null
                                                : Number(x.target.value)
                                            : x.target.value || null,
                                    )
                                }
                            />
                        )}
                        <InputError message={e[`config.${f.key}`]} />
                    </div>
                );
            })}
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
            <Button type="submit" loading={form.processing}>
                {__('Save')}
            </Button>
        </form>
    );
}

function TestEmailForm({ provider, onDone }: { provider: Provider; onDone: () => void }) {
    const __ = useTrans();
    const { auth } = usePage().props;
    const form = useForm({
        to: auth.user?.email ?? '',
        subject: __('Test email'),
        text: __('This is a test email. If you can read it, email sending works.'),
    });
    return (
        <form
            className="grid gap-4 px-4 pb-6"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(providersRoutes.sendTest.url({ provider: provider.id }), {
                    preserveScroll: true,
                    onSuccess: onDone,
                });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="te-to">{__('Send to')}</Label>
                <Input
                    id="te-to"
                    type="email"
                    required
                    value={form.data.to}
                    onChange={(x) => form.setData('to', x.target.value)}
                />
                <InputError message={form.errors.to} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="te-subject">{__('Subject')}</Label>
                <Input
                    id="te-subject"
                    required
                    value={form.data.subject}
                    onChange={(x) => form.setData('subject', x.target.value)}
                />
                <InputError message={form.errors.subject} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="te-text">{__('Message')}</Label>
                <Textarea
                    id="te-text"
                    rows={4}
                    value={form.data.text}
                    onChange={(x) => form.setData('text', x.target.value)}
                />
                <InputError message={form.errors.text} />
            </div>
            <Button type="submit" loading={form.processing}>
                {__('Send')}
            </Button>
        </form>
    );
}

const statusIcon = (status: string) =>
    status === 'verified' || status === 'not_needed'
        ? CheckCircle2
        : status === 'unknown'
          ? CircleHelp
          : CircleAlert;

function DomainsTab({ domains, providers }: { domains: Domain[]; providers: Provider[] }) {
    const __ = useTrans();
    const form = useForm({ domain: '', provider_id: providers[0]?.id ?? '' });

    return (
        <div className="grid gap-3">
            <form
                className="flex flex-wrap items-end gap-2 rounded-2xl border border-border/70 bg-card p-4 dark:border-transparent"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({ ...d, provider_id: d.provider_id || null }));
                    form.post(domainsRoutes.store.url(), {
                        preserveScroll: true,
                        onSuccess: () => form.reset('domain'),
                    });
                }}
            >
                <div className="grid min-w-56 flex-1 gap-1.5">
                    <Label htmlFor="ed-domain">{__('Domain you send from')}</Label>
                    <Input
                        id="ed-domain"
                        placeholder="example.co.ke"
                        required
                        value={form.data.domain}
                        onChange={(x) => form.setData('domain', x.target.value.trim())}
                    />
                    <InputError message={form.errors.domain} />
                </div>
                {providers.length > 0 && (
                    <div className="grid min-w-44 gap-1.5">
                        <Label htmlFor="ed-provider">{__('Sent through')}</Label>
                        <Select
                            value={form.data.provider_id}
                            onValueChange={(v) => form.setData('provider_id', v)}
                        >
                            <SelectTrigger id="ed-provider">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {providers.map((p) => (
                                    <SelectItem key={p.id} value={p.id}>
                                        {p.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}
                <Button type="submit" loading={form.processing}>
                    <Plus className="size-4" />
                    {__('Add domain')}
                </Button>
            </form>
            {domains.length === 0 ? (
                <EmptyState
                    icon={<Globe className="size-6" />}
                    title={__('No sending domain yet')}
                    description={__(
                        'Add the domain of your email address (for example example.co.ke). We show the DNS records to add so mail lands in the inbox, not spam.',
                    )}
                />
            ) : (
                domains.map((d) => (
                    <section
                        key={d.id}
                        className="grid gap-3 rounded-2xl border border-border/70 bg-card p-4 dark:border-transparent"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-display text-xl">{d.domain}</span>
                            {d.verified_at ? (
                                <Badge className="gap-1">
                                    <CheckCircle2 className="size-3" />
                                    {__('Ready to send')}
                                </Badge>
                            ) : (
                                <Badge variant="outline" className="gap-1">
                                    <CircleAlert className="size-3" />
                                    {__('DNS records needed')}
                                </Badge>
                            )}
                            <span className="text-xs text-muted-foreground">
                                {d.last_checked_at
                                    ? __('Checked :time', {
                                          time: new Date(d.last_checked_at).toLocaleString(),
                                      })
                                    : ''}
                            </span>
                            <div className="ms-auto flex gap-1">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            domainsRoutes.check.url({ domain: d.id }),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <RefreshCw className="size-4" />
                                    {__('Check again')}
                                </Button>
                                <ConfirmDialog
                                    trigger={
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={__('Remove')}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    }
                                    title={__('Remove :name?', { name: d.domain })}
                                    description={__(
                                        'Sender addresses on this domain are removed too.',
                                    )}
                                    confirmLabel={__('Remove')}
                                    destructive
                                    onConfirm={(close) =>
                                        router.delete(domainsRoutes.destroy.url({ domain: d.id }), {
                                            preserveScroll: true,
                                            onFinish: close,
                                        })
                                    }
                                />
                            </div>
                        </div>
                        <ul className="grid gap-2">
                            {d.records.map((r) => {
                                const Icon = statusIcon(r.status);
                                return (
                                    <li
                                        key={`${r.purpose}-${r.host}`}
                                        className="grid gap-2 rounded-2xl bg-muted/60 p-3 text-sm md:grid-cols-[9rem_1fr]"
                                    >
                                        <div className="flex items-center gap-2">
                                            <Icon
                                                className={cn(
                                                    'size-4 shrink-0',
                                                    r.status === 'verified'
                                                        ? 'text-success'
                                                        : r.status === 'unknown'
                                                          ? 'text-muted-foreground'
                                                          : 'text-warning-foreground dark:text-warning',
                                                )}
                                                aria-hidden
                                            />
                                            <span className="font-semibold uppercase">
                                                {__(`dns.${r.purpose}`)}
                                            </span>
                                            <span className="sr-only">
                                                {__(`dns.status.${r.status}`)}
                                            </span>
                                        </div>
                                        <div className="grid min-w-0 gap-1">
                                            <p className="text-xs text-muted-foreground">
                                                {__(`dns.help.${r.purpose}`)}
                                            </p>
                                            <div className="grid gap-1 font-mono text-xs sm:grid-cols-[4rem_1fr]">
                                                <span className="text-muted-foreground">
                                                    {r.type}
                                                </span>
                                                <span className="flex min-w-0 items-center gap-1 break-all">
                                                    {r.host}
                                                    <CopyButton value={r.host} />
                                                </span>
                                                {r.value !== '' && (
                                                    <>
                                                        <span className="text-muted-foreground">
                                                            {__('Value')}
                                                        </span>
                                                        <span className="flex min-w-0 items-center gap-1 break-all">
                                                            {r.value}
                                                            <CopyButton value={r.value} />
                                                        </span>
                                                    </>
                                                )}
                                            </div>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                ))
            )}
        </div>
    );
}

function IdentitiesTab({
    identities,
    domains,
    branches,
    categories,
}: {
    identities: Identity[];
    domains: Domain[];
    branches: { id: string; name: string }[];
    categories: string[];
}) {
    const __ = useTrans();
    const [editing, setEditing] = useState<Identity | 'new' | null>(null);

    return (
        <div className="grid gap-3">
            <div className="flex justify-end">
                <Button
                    size="sm"
                    onClick={() => setEditing('new')}
                    disabled={domains.length === 0}
                    disabledReason={__('Add a sending domain first.')}
                >
                    <Plus className="size-4" />
                    {__('Add sender')}
                </Button>
            </div>
            {identities.length === 0 ? (
                <EmptyState
                    icon={<AtSign className="size-6" />}
                    title={__('No sender address yet')}
                    description={__(
                        'Add the name and address your emails come from, for example "Your Business" <hello@example.co.ke>.',
                    )}
                />
            ) : (
                <ul className="grid gap-3 md:grid-cols-2">
                    {identities.map((i) => (
                        <li
                            key={i.id}
                            className="flex flex-col gap-2 rounded-2xl border border-border/70 bg-card p-4 dark:border-transparent"
                        >
                            <div className="flex items-start gap-2">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-medium">{i.from_name}</p>
                                    <p className="truncate text-sm text-muted-foreground">
                                        {i.from_email}
                                    </p>
                                </div>
                                {i.is_default && (
                                    <Badge className="gap-1">
                                        <Star className="size-3" />
                                        {__('Default')}
                                    </Badge>
                                )}
                            </div>
                            <div className="flex flex-wrap gap-1 text-xs">
                                {i.categories_allowed.length === 0 ? (
                                    <Badge variant="outline">{__('All message types')}</Badge>
                                ) : (
                                    i.categories_allowed.map((c) => (
                                        <Badge key={c} variant="outline">
                                            {__(`category.${c}`)}
                                        </Badge>
                                    ))
                                )}
                                {i.branch_id && (
                                    <Badge variant="secondary">
                                        {branches.find((b) => b.id === i.branch_id)?.name}
                                    </Badge>
                                )}
                            </div>
                            <div className="mt-auto flex gap-1">
                                <Button size="sm" variant="ghost" onClick={() => setEditing(i)}>
                                    {__('Edit')}
                                </Button>
                                <ConfirmDialog
                                    trigger={
                                        <Button size="sm" variant="ghost">
                                            {__('Remove')}
                                        </Button>
                                    }
                                    title={__('Remove :name?', { name: i.from_email })}
                                    confirmLabel={__('Remove')}
                                    destructive
                                    onConfirm={(close) =>
                                        router.delete(
                                            identitiesRoutes.destroy.url({ identity: i.id }),
                                            { preserveScroll: true, onFinish: close },
                                        )
                                    }
                                />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Sheet open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>
                            {editing === 'new' ? __('Add sender') : __('Edit sender')}
                        </SheetTitle>
                    </SheetHeader>
                    {editing !== null && (
                        <IdentityForm
                            key={editing === 'new' ? 'new' : editing.id}
                            identity={editing === 'new' ? null : editing}
                            domains={domains}
                            branches={branches}
                            categories={categories}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </div>
    );
}

function IdentityForm({
    identity,
    domains,
    branches,
    categories,
    onDone,
}: {
    identity: Identity | null;
    domains: Domain[];
    branches: { id: string; name: string }[];
    categories: string[];
    onDone: () => void;
}) {
    const __ = useTrans();
    const form = useForm({
        domain_id: identity?.domain_id ?? domains[0]?.id ?? '',
        branch_id: identity?.branch_id ?? '',
        from_name: identity?.from_name ?? '',
        from_email: identity?.from_email ?? '',
        reply_to: identity?.reply_to ?? '',
        categories_allowed: identity?.categories_allowed ?? [],
        is_default: identity?.is_default ?? false,
        signature_html: identity?.signature_html ?? '',
    });
    const domain = domains.find((d) => d.id === form.data.domain_id);
    const e = form.errors as Record<string, string | undefined>;

    return (
        <form
            className="grid gap-4 px-4 pb-6"
            onSubmit={(ev) => {
                ev.preventDefault();
                form.transform((d) => ({
                    ...d,
                    branch_id: d.branch_id || null,
                    reply_to: d.reply_to || null,
                    signature_html: d.signature_html || null,
                }));
                if (identity)
                    form.put(identitiesRoutes.update.url({ identity: identity.id }), {
                        onSuccess: onDone,
                    });
                else form.post(identitiesRoutes.store.url(), { onSuccess: onDone });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="ei-domain">{__('Domain')}</Label>
                <Select
                    value={form.data.domain_id}
                    onValueChange={(v) => form.setData('domain_id', v)}
                >
                    <SelectTrigger id="ei-domain">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {domains.map((d) => (
                            <SelectItem key={d.id} value={d.id}>
                                {d.domain}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                {domain && !domain.verified_at && (
                    <p className="text-xs text-warning-foreground dark:text-warning">
                        {__(
                            'This domain is not verified yet. Emails may land in spam until its DNS records are added.',
                        )}
                    </p>
                )}
                <InputError message={e.domain_id} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ei-name">{__('Display name')}</Label>
                <Input
                    id="ei-name"
                    required
                    maxLength={120}
                    value={form.data.from_name}
                    onChange={(x) => form.setData('from_name', x.target.value)}
                />
                <InputError message={e.from_name} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ei-email">{__('From address')}</Label>
                <Input
                    id="ei-email"
                    type="email"
                    required
                    placeholder={domain ? `hello@${domain.domain}` : ''}
                    value={form.data.from_email}
                    onChange={(x) => form.setData('from_email', x.target.value.trim())}
                />
                <InputError message={e.from_email} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ei-reply">{__('Replies go to (optional)')}</Label>
                <Input
                    id="ei-reply"
                    type="email"
                    value={form.data.reply_to}
                    onChange={(x) => form.setData('reply_to', x.target.value.trim())}
                />
                <InputError message={e.reply_to} />
            </div>
            {branches.length > 1 && (
                <div className="grid gap-1.5">
                    <Label htmlFor="ei-branch">{__('Branch')}</Label>
                    <Select
                        value={form.data.branch_id || 'all'}
                        onValueChange={(v) => form.setData('branch_id', v === 'all' ? '' : v)}
                    >
                        <SelectTrigger id="ei-branch">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{__('All branches')}</SelectItem>
                            {branches.map((b) => (
                                <SelectItem key={b.id} value={b.id}>
                                    {b.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}
            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">
                    {__('Use for (leave empty for all)')}
                </legend>
                <div className="flex flex-wrap gap-3">
                    {categories.map((c) => (
                        <label key={c} className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.categories_allowed.includes(c)}
                                onCheckedChange={(v) =>
                                    form.setData(
                                        'categories_allowed',
                                        v === true
                                            ? [...form.data.categories_allowed, c]
                                            : form.data.categories_allowed.filter((x) => x !== c),
                                    )
                                }
                            />
                            {__(`category.${c}`)}
                        </label>
                    ))}
                </div>
                <InputError message={e.categories_allowed} />
            </fieldset>
            <div className="grid gap-1.5">
                <Label htmlFor="ei-signature">{__('Signature (optional)')}</Label>
                <Textarea
                    id="ei-signature"
                    rows={3}
                    value={form.data.signature_html}
                    onChange={(x) => form.setData('signature_html', x.target.value)}
                />
                <InputError message={e.signature_html} />
            </div>
            <label className="flex items-center gap-2 text-sm">
                <Switch
                    checked={form.data.is_default}
                    onCheckedChange={(v) => form.setData('is_default', v)}
                />
                {__('Default sender')}
            </label>
            <Button type="submit" loading={form.processing}>
                {__('Save')}
            </Button>
        </form>
    );
}
