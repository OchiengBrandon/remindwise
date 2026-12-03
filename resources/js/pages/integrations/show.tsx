import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Activity, ArrowLeft, LogIn, Play, RefreshCw, Unplug } from 'lucide-react';
import { CopyButton } from '@/components/foundation/display';
import { EmptyState } from '@/components/foundation/states';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { IntegrationIcon, statusVariant } from '@/components/integrations/integration-icon';
import type { FieldValues, SchemaField } from '@/components/integrations/schema-fields';
import { SchemaFields } from '@/components/integrations/schema-fields';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/layout/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useTrans } from '@/lib/i18n';
import { destroy, execute, index, signIn, sync, test, update } from '@/routes/integrations';

type Connection = {
    id: string;
    definition_key: string;
    name: string;
    status: string;
    last_error: string | null;
    last_error_at: string | null;
    last_success_at: string | null;
    consecutive_failures: number;
    config: FieldValues;
    credentials_set: string[];
    signed_in: boolean;
    webhook_url: string;
};
type Definition = {
    key: string;
    name: string;
    category: string;
    description: string;
    icon: string;
    uses_oauth: boolean;
    config_schema: SchemaField[];
    credentials_schema: SchemaField[];
    actions: Record<string, { label: string; input: SchemaField[] }>;
    sync_jobs: Record<string, { label: string; every_minutes: number }>;
    triggers: Record<string, { label: string }>;
    docs_url: string | null;
    redirect_uri: string | null;
};
type Run = {
    id: string;
    job_key: string;
    status: string;
    stats: Record<string, number> | null;
    error: string | null;
    started_at: string;
    finished_at: string | null;
};
type Log = {
    id: string;
    direction: 'in' | 'out';
    method: string;
    url: string;
    status_code: number | null;
    duration_ms: number | null;
    request: unknown;
    response: unknown;
    error: string | null;
    created_at: string;
};
type ActionResult = { action: string; ok: boolean; output: unknown };

const when = (iso: string | null): string => (iso ? new Date(iso).toLocaleString() : '—');

/** One connection: status, settings, actions tester, sync history and request log (spec 13 §4). */
export default function IntegrationShow({
    connection,
    definition,
    runs,
    logs,
}: {
    connection: Connection;
    definition: Definition;
    runs: Run[];
    logs: Log[];
}) {
    const __ = useTrans();
    const disconnected = connection.status === 'disconnected';
    const actions = Object.entries(definition.actions);
    const jobs = Object.entries(definition.sync_jobs);
    const post = (url: string) => router.post(url, {}, { preserveScroll: true });

    return (
        <>
            <Head title={connection.name} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Link
                    href={index()}
                    className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    {__('Integrations')}
                </Link>
                <PageHeader
                    title={
                        <span className="flex items-center gap-3">
                            <IntegrationIcon
                                icon={definition.icon}
                                category={definition.category}
                            />
                            {connection.name}
                            <Badge variant={statusVariant(connection.status)}>
                                {__(`integration.status.${connection.status}`)}
                            </Badge>
                        </span>
                    }
                    description={definition.name}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {definition.uses_oauth && !disconnected && (
                                <Button
                                    size="sm"
                                    variant={connection.signed_in ? 'outline' : 'default'}
                                    onClick={() => post(signIn.url({ connection: connection.id }))}
                                >
                                    <LogIn className="size-4" />
                                    {connection.signed_in ? __('Sign in again') : __('Sign in')}
                                </Button>
                            )}
                            {!disconnected && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => post(test.url({ connection: connection.id }))}
                                >
                                    <Activity className="size-4" />
                                    {__('Test connection')}
                                </Button>
                            )}
                            <ConfirmDialog
                                trigger={
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="text-destructive"
                                    >
                                        <Unplug className="size-4" />
                                        {disconnected ? __('Remove') : __('Disconnect')}
                                    </Button>
                                }
                                title={
                                    disconnected ? __('Remove this connection?') : __('Disconnect?')
                                }
                                description={
                                    disconnected
                                        ? __('The connection and its history are deleted.')
                                        : __(
                                              'Stored keys and sign-in are deleted. Nothing more is sent or received.',
                                          )
                                }
                                confirmLabel={disconnected ? __('Remove') : __('Disconnect')}
                                onConfirm={(close) =>
                                    router.delete(destroy.url({ connection: connection.id }), {
                                        onFinish: close,
                                    })
                                }
                            />
                        </div>
                    }
                />

                {connection.status === 'error' && connection.last_error && (
                    <p className="rounded-2xl border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">
                        {connection.last_error}
                    </p>
                )}
                {connection.status === 'pending_auth' && (
                    <p className="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-800 dark:text-amber-200">
                        {__('Sign in to finish connecting this account.')}
                    </p>
                )}

                <dl className="grid gap-x-6 gap-y-2 rounded-2xl border p-4 text-sm sm:grid-cols-[12rem_1fr]">
                    <dt className="text-muted-foreground">{__('Last success')}</dt>
                    <dd>{when(connection.last_success_at)}</dd>
                    <dt className="text-muted-foreground">{__('Last error')}</dt>
                    <dd>
                        {connection.last_error_at
                            ? `${when(connection.last_error_at)} · ${connection.last_error ?? ''}`
                            : '—'}
                    </dd>
                    {Object.keys(definition.triggers).length > 0 && (
                        <>
                            <dt className="text-muted-foreground">{__('Callback URL')}</dt>
                            <dd className="flex min-w-0 items-center gap-1 font-mono text-xs break-all">
                                {connection.webhook_url}{' '}
                                <CopyButton value={connection.webhook_url} />
                            </dd>
                        </>
                    )}
                    {definition.redirect_uri && (
                        <>
                            <dt className="text-muted-foreground">{__('Sign-in redirect URI')}</dt>
                            <dd className="flex min-w-0 items-center gap-1 font-mono text-xs break-all">
                                {definition.redirect_uri}{' '}
                                <CopyButton value={definition.redirect_uri} />
                            </dd>
                        </>
                    )}
                </dl>

                <Tabs defaultValue="settings">
                    <TabsList className="flex-wrap">
                        <TabsTrigger value="settings">{__('Settings')}</TabsTrigger>
                        {actions.length > 0 && (
                            <TabsTrigger value="actions">{__('Try an action')}</TabsTrigger>
                        )}
                        {jobs.length > 0 && (
                            <TabsTrigger value="sync">{__('Sync history')}</TabsTrigger>
                        )}
                        <TabsTrigger value="logs">{__('Request log')}</TabsTrigger>
                    </TabsList>
                    <TabsContent value="settings" className="pt-4">
                        <SettingsForm connection={connection} definition={definition} />
                    </TabsContent>
                    {actions.length > 0 && (
                        <TabsContent value="actions" className="grid gap-4 pt-4">
                            {actions.map(([key, action]) => (
                                <ActionTester
                                    key={key}
                                    connectionId={connection.id}
                                    actionKey={key}
                                    label={action.label}
                                    fields={action.input}
                                    disabled={disconnected}
                                />
                            ))}
                        </TabsContent>
                    )}
                    {jobs.length > 0 && (
                        <TabsContent value="sync" className="grid gap-4 pt-4">
                            <div className="flex flex-wrap gap-2">
                                {jobs.map(([key, job]) => (
                                    <Button
                                        key={key}
                                        size="sm"
                                        variant="outline"
                                        disabled={disconnected}
                                        onClick={() =>
                                            post(sync.url({ connection: connection.id, job: key }))
                                        }
                                    >
                                        <RefreshCw className="size-4" />
                                        {__('Run now: :job', { job: __(job.label) })}
                                    </Button>
                                ))}
                            </div>
                            {runs.length === 0 ? (
                                <EmptyState
                                    title={__('No sync yet')}
                                    description={__('Syncs run automatically every few minutes.')}
                                />
                            ) : (
                                <ul className="divide-y rounded-2xl border text-sm">
                                    {runs.map((r) => (
                                        <li
                                            key={r.id}
                                            className="flex flex-wrap items-center gap-2 p-3"
                                        >
                                            <Badge
                                                variant={
                                                    r.status === 'failed'
                                                        ? 'destructive'
                                                        : r.status === 'running'
                                                          ? 'outline'
                                                          : 'secondary'
                                                }
                                            >
                                                {__(`integration.run.${r.status}`)}
                                            </Badge>
                                            <span className="font-medium">
                                                {__(
                                                    definition.sync_jobs[r.job_key]?.label ??
                                                        r.job_key,
                                                )}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {when(r.started_at)}
                                            </span>
                                            <span className="ms-auto text-xs text-muted-foreground">
                                                {r.error ??
                                                    Object.entries(r.stats ?? {})
                                                        .map(([k, v]) => `${__(k)}: ${v}`)
                                                        .join(' · ')}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </TabsContent>
                    )}
                    <TabsContent value="logs" className="pt-4">
                        {logs.length === 0 ? (
                            <EmptyState
                                title={__('No requests yet')}
                                description={__(
                                    'Every call to and from this service is listed here, with keys hidden.',
                                )}
                            />
                        ) : (
                            <ul className="divide-y rounded-2xl border text-sm">
                                {logs.map((l) => (
                                    <li key={l.id}>
                                        <details className="group p-3">
                                            <summary className="flex cursor-pointer list-none flex-wrap items-center gap-2">
                                                <Badge variant="outline">
                                                    {l.direction === 'in' ? __('In') : __('Out')}
                                                </Badge>
                                                <span className="font-mono text-xs">
                                                    {l.method}
                                                </span>
                                                <span className="min-w-0 flex-1 truncate font-mono text-xs">
                                                    {l.url}
                                                </span>
                                                <Badge
                                                    variant={
                                                        l.status_code !== null &&
                                                        l.status_code < 400
                                                            ? 'secondary'
                                                            : 'destructive'
                                                    }
                                                >
                                                    {l.status_code ?? __('No answer')}
                                                </Badge>
                                                <span className="text-xs text-muted-foreground">
                                                    {l.duration_ms !== null
                                                        ? `${l.duration_ms} ms · `
                                                        : ''}
                                                    {when(l.created_at)}
                                                </span>
                                            </summary>
                                            <div className="mt-3 grid gap-2 md:grid-cols-2">
                                                <pre className="max-h-64 overflow-auto rounded-md bg-muted p-2 text-xs">
                                                    {JSON.stringify(l.request, null, 2)}
                                                </pre>
                                                <pre className="max-h-64 overflow-auto rounded-md bg-muted p-2 text-xs">
                                                    {l.error ?? JSON.stringify(l.response, null, 2)}
                                                </pre>
                                            </div>
                                        </details>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </TabsContent>
                </Tabs>
            </div>
        </>
    );
}

function SettingsForm({
    connection,
    definition,
}: {
    connection: Connection;
    definition: Definition;
}) {
    const __ = useTrans();
    const form = useForm<{ name: string; config: FieldValues; credentials: FieldValues }>({
        name: connection.name,
        config: connection.config,
        credentials: {},
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form
            className="grid max-w-xl gap-6"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(update.url({ connection: connection.id }), {
                    preserveScroll: true,
                    onSuccess: () => form.setData('credentials', {}),
                });
            }}
        >
            <div className="grid gap-2">
                <Label htmlFor="name">{__('Name')}</Label>
                <Input
                    id="name"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    required
                />
                <InputError message={form.errors.name} />
            </div>
            <SchemaFields
                fields={definition.config_schema}
                values={form.data.config}
                errors={errors}
                prefix="config"
                onChange={(k, v) => form.setData('config', { ...form.data.config, [k]: v })}
            />
            {definition.credentials_schema.length > 0 && (
                <fieldset className="grid gap-3 rounded-2xl border p-3">
                    <legend className="px-1 text-sm font-medium">{__('Keys')}</legend>
                    <SchemaFields
                        fields={definition.credentials_schema}
                        values={form.data.credentials}
                        errors={errors}
                        prefix="credentials"
                        storedSecrets={connection.credentials_set}
                        onChange={(k, v) =>
                            form.setData('credentials', { ...form.data.credentials, [k]: v })
                        }
                    />
                </fieldset>
            )}
            <Button type="submit" className="w-fit" disabled={form.processing}>
                {form.processing && <Spinner />}
                {__('Save')}
            </Button>
        </form>
    );
}

function ActionTester({
    connectionId,
    actionKey,
    label,
    fields,
    disabled,
}: {
    connectionId: string;
    actionKey: string;
    label: string;
    fields: SchemaField[];
    disabled: boolean;
}) {
    const __ = useTrans();
    const flash = usePage().flash as { action_result?: ActionResult } | undefined;
    const result = flash?.action_result?.action === actionKey ? flash.action_result : null;
    const form = useForm<{ input: FieldValues }>({
        input: Object.fromEntries(fields.map((f) => [f.key, f.default ?? ''])),
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form
            className="grid gap-4 rounded-2xl border p-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(execute.url({ connection: connectionId, action: actionKey }), {
                    preserveScroll: true,
                    preserveState: true,
                });
            }}
        >
            <p className="font-medium">{__(label)}</p>
            <SchemaFields
                fields={fields}
                values={form.data.input}
                errors={errors}
                prefix="input"
                onChange={(k, v) => form.setData('input', { ...form.data.input, [k]: v })}
            />
            <Button
                type="submit"
                size="sm"
                className="w-fit"
                disabled={disabled || form.processing}
            >
                {form.processing ? <Spinner /> : <Play className="size-4" />}
                {__('Run')}
            </Button>
            {result && (
                <pre
                    className={`max-h-72 overflow-auto rounded-md p-3 text-xs ${result.ok ? 'bg-muted' : 'bg-destructive/10 text-destructive'}`}
                >
                    {JSON.stringify(result.output, null, 2)}
                </pre>
            )}
        </form>
    );
}
