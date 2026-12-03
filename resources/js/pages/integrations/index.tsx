import { Head, Link, useForm } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { EmptyState } from '@/components/foundation/states';
import { IntegrationIcon, statusVariant } from '@/components/integrations/integration-icon';
import type { FieldValues, SchemaField } from '@/components/integrations/schema-fields';
import { SchemaFields } from '@/components/integrations/schema-fields';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/layout/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/lib/i18n';
import { show, store } from '@/routes/integrations';

type Definition = {
    key: string;
    name: string;
    category: string;
    description: string;
    icon: string;
    auth_type: string;
    config_schema: SchemaField[];
    credentials_schema: SchemaField[];
    docs_url: string | null;
    is_beta: boolean;
    defaults: FieldValues;
};
type Connection = {
    id: string;
    definition_key: string;
    name: string;
    status: string;
    last_error: string | null;
    last_success_at: string | null;
};

const CATEGORY_LABELS: Record<string, string> = {
    calendar: 'Calendars',
    payments: 'Payments',
    productivity: 'Team chat and productivity',
    webhooks: 'Webhooks and APIs',
    data_import: 'Data import',
    clinical: 'Clinical systems',
    messaging: 'Messaging',
    accounting: 'Accounting',
};

/** Integrations catalogue (spec 13 §4): connected accounts on top, then every connector by category. */
export default function Integrations({
    definitions,
    connections,
}: {
    definitions: Definition[];
    connections: Connection[];
}) {
    const __ = useTrans();
    const [query, setQuery] = useState('');
    const [connecting, setConnecting] = useState<Definition | null>(null);
    const byKey = useMemo(
        () => Object.fromEntries(definitions.map((d) => [d.key, d])),
        [definitions],
    );

    const filtered = definitions.filter((d) =>
        `${d.name} ${__(d.description)} ${d.category}`
            .toLowerCase()
            .includes(query.trim().toLowerCase()),
    );
    const categories = [...new Set(filtered.map((d) => d.category))];

    return (
        <>
            <Head title={__('Integrations')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={__('Integrations')}
                    description={__(
                        'Connect calendars, payments, chat tools and your other systems.',
                    )}
                />

                {connections.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-sm font-semibold text-muted-foreground">
                            {__('Connected')}
                        </h2>
                        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {connections.map((c) => {
                                const d = byKey[c.definition_key];
                                return (
                                    <li key={c.id}>
                                        <Link
                                            href={show({ connection: c.id })}
                                            className="flex items-center gap-3 rounded-2xl border border-border/70 bg-card p-4 transition hover:border-primary/40 hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:border-transparent"
                                        >
                                            <IntegrationIcon
                                                icon={d?.icon ?? 'plug'}
                                                category={d?.category ?? ''}
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate font-medium">{c.name}</p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {d?.name ?? c.definition_key}
                                                </p>
                                            </div>
                                            <Badge variant={statusVariant(c.status)}>
                                                {__(`integration.status.${c.status}`)}
                                            </Badge>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}

                <div className="relative max-w-sm">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder={__('Search integrations')}
                        className="ps-9"
                        aria-label={__('Search integrations')}
                    />
                </div>

                {filtered.length === 0 ? (
                    <EmptyState
                        title={__('No integration matches your search')}
                        description={__('Try another word, or clear the search.')}
                        action={
                            <Button variant="outline" onClick={() => setQuery('')}>
                                {__('Clear search')}
                            </Button>
                        }
                    />
                ) : (
                    categories.map((category) => (
                        <section key={category} className="grid gap-3">
                            <h2 className="text-sm font-semibold text-muted-foreground">
                                {__(CATEGORY_LABELS[category] ?? category)}
                            </h2>
                            <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                {filtered
                                    .filter((d) => d.category === category)
                                    .map((d) => (
                                        <li
                                            key={d.key}
                                            className="flex flex-col gap-3 rounded-2xl border border-border/70 bg-card p-4 dark:border-transparent"
                                        >
                                            <div className="flex items-start gap-3">
                                                <IntegrationIcon
                                                    icon={d.icon}
                                                    category={d.category}
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <p className="flex items-center gap-2 font-medium">
                                                        {d.name}
                                                        {d.is_beta && (
                                                            <Badge variant="outline">
                                                                {__('Beta')}
                                                            </Badge>
                                                        )}
                                                    </p>
                                                    <p className="text-sm text-muted-foreground">
                                                        {__(d.description)}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="mt-auto flex items-center justify-between gap-2">
                                                {d.docs_url ? (
                                                    <a
                                                        href={d.docs_url}
                                                        target="_blank"
                                                        rel="noreferrer noopener"
                                                        className="text-xs text-muted-foreground underline-offset-4 hover:underline"
                                                    >
                                                        {__('How it works')}
                                                    </a>
                                                ) : (
                                                    <span />
                                                )}
                                                <Button size="sm" onClick={() => setConnecting(d)}>
                                                    {__('Connect')}
                                                </Button>
                                            </div>
                                        </li>
                                    ))}
                            </ul>
                        </section>
                    ))
                )}
            </div>

            <Sheet open={connecting !== null} onOpenChange={(o) => !o && setConnecting(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    {connecting && (
                        <ConnectForm
                            key={connecting.key}
                            definition={connecting}
                            onDone={() => setConnecting(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function ConnectForm({ definition, onDone }: { definition: Definition; onDone: () => void }) {
    const __ = useTrans();
    const form = useForm<{
        definition_key: string;
        name: string;
        config: FieldValues;
        credentials: FieldValues;
    }>({
        definition_key: definition.key,
        name: definition.name,
        config: { ...definition.defaults },
        credentials: {},
    });
    const errors = form.errors as Record<string, string | undefined>;
    const oauth = definition.auth_type === 'oauth2';

    return (
        <form
            className="flex flex-col gap-6 p-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(store.url(), { onSuccess: onDone, preserveScroll: true });
            }}
        >
            <SheetHeader className="p-0">
                <SheetTitle>{__('Connect :name', { name: definition.name })}</SheetTitle>
                <SheetDescription>{__(definition.description)}</SheetDescription>
            </SheetHeader>
            <div className="grid gap-2">
                <Label htmlFor="connection-name">{__('Name')}</Label>
                <Input
                    id="connection-name"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    required
                />
                <InputError message={form.errors.name} />
            </div>
            {definition.config_schema.length > 0 && (
                <SchemaFields
                    fields={definition.config_schema}
                    values={form.data.config}
                    errors={errors}
                    prefix="config"
                    onChange={(k, v) => form.setData('config', { ...form.data.config, [k]: v })}
                />
            )}
            {definition.credentials_schema.length > 0 && (
                <fieldset className="grid gap-3 rounded-2xl border p-3">
                    <legend className="px-1 text-sm font-medium">{__('Keys')}</legend>
                    <p className="text-xs text-muted-foreground">
                        {__('Stored encrypted. Nobody can read them back, including you.')}
                    </p>
                    <SchemaFields
                        fields={definition.credentials_schema}
                        values={form.data.credentials}
                        errors={errors}
                        prefix="credentials"
                        onChange={(k, v) =>
                            form.setData('credentials', { ...form.data.credentials, [k]: v })
                        }
                    />
                </fieldset>
            )}
            <Button type="submit" disabled={form.processing}>
                {form.processing && <Spinner />}
                {oauth ? __('Continue to sign in') : __('Connect and test')}
            </Button>
        </form>
    );
}
