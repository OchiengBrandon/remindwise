import { Head, router, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/foundation/states';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/layout/page-header';
import { SmsComposer, type Variable } from '@/components/messaging/sms-composer';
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
import { useTrans } from '@/lib/i18n';
import { destroy, store, update } from '@/routes/templates';

type Template = {
    id: string;
    key: string;
    language: string;
    name: string;
    category: string;
    body: string;
    is_active: boolean;
    version: number;
};

export default function Templates({
    templates,
    languages,
    categories,
    variables,
    max_segments,
}: {
    templates: Template[];
    languages: string[];
    categories: string[];
    variables: Variable[];
    max_segments: number;
}) {
    const __ = useTrans();
    const [q, setQ] = useState('');
    const [editing, setEditing] = useState<Template | { key?: string; language?: string } | null>(
        null,
    );
    const groups = useMemo(() => {
        const map = new Map<string, Template[]>();
        templates
            .filter((t) => `${t.name} ${t.key} ${t.body}`.toLowerCase().includes(q.toLowerCase()))
            .forEach((t) => map.set(t.key, [...(map.get(t.key) ?? []), t]));
        return [...map.entries()];
    }, [templates, q]);

    return (
        <>
            <Head title={__('SMS templates')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('SMS templates')}
                    description={__(
                        'Messages used by reminders, schedules and quick send. Each can have a version per language.',
                    )}
                    actions={
                        <Button size="sm" onClick={() => setEditing({})}>
                            <Plus className="size-4" />
                            {__('New template')}
                        </Button>
                    }
                />
                <Input
                    type="search"
                    className="sm:max-w-sm"
                    placeholder={__('Search templates…')}
                    aria-label={__('Search')}
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                />
                {groups.length === 0 ? (
                    <EmptyState
                        title={__('No templates')}
                        action={
                            <Button onClick={() => setEditing({})}>{__('New template')}</Button>
                        }
                    />
                ) : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {groups.map(([key, variants]) => (
                            <li key={key} className="flex flex-col gap-2 rounded-2xl border p-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium">{variants[0].name}</span>
                                    <code className="text-xs text-muted-foreground">{key}</code>
                                    <Badge variant="outline">
                                        {__(`category.${variants[0].category}`)}
                                    </Badge>
                                </div>
                                {variants.map((t) => (
                                    <button
                                        key={t.id}
                                        type="button"
                                        onClick={() => setEditing(t)}
                                        className="rounded-md bg-muted/40 p-2 text-start text-sm hover:bg-muted"
                                    >
                                        <span className="me-2 text-xs font-semibold uppercase">
                                            {t.language}
                                        </span>
                                        {!t.is_active && (
                                            <Badge variant="secondary">{__('Inactive')}</Badge>
                                        )}
                                        <span className="line-clamp-2 whitespace-pre-wrap">
                                            {t.body}
                                        </span>
                                    </button>
                                ))}
                                {languages
                                    .filter((l) => !variants.some((v) => v.language === l))
                                    .map((l) => (
                                        <Button
                                            key={l}
                                            size="sm"
                                            variant="ghost"
                                            className="justify-start"
                                            onClick={() =>
                                                setEditing({
                                                    ...variants[0],
                                                    id: undefined,
                                                    language: l,
                                                    body: '',
                                                } as unknown as Template)
                                            }
                                        >
                                            <Plus className="size-4" />
                                            {__('Add :language version', {
                                                language: __(`language.${l}`),
                                            })}
                                        </Button>
                                    ))}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <Sheet open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
                    <SheetHeader>
                        <SheetTitle>
                            {editing && 'id' in editing && editing.id
                                ? __('Edit template')
                                : __('New template')}
                        </SheetTitle>
                    </SheetHeader>
                    {editing !== null && (
                        <TemplateForm
                            key={JSON.stringify(editing).slice(0, 80)}
                            template={editing as Partial<Template>}
                            languages={languages}
                            categories={categories}
                            variables={variables}
                            maxSegments={max_segments}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function TemplateForm({
    template,
    languages,
    categories,
    variables,
    maxSegments,
    onDone,
}: {
    template: Partial<Template>;
    languages: string[];
    categories: string[];
    variables: Variable[];
    maxSegments: number;
    onDone: () => void;
}) {
    const __ = useTrans();
    const form = useForm({
        key: template.key ?? '',
        language: template.language ?? languages[0] ?? 'en',
        name: template.name ?? '',
        category: template.category ?? categories[0] ?? 'reminder',
        body: template.body ?? '',
        is_active: template.is_active ?? true,
    });
    const e = form.errors as Record<string, string | undefined>;
    const editing = !!template.id;

    return (
        <form
            className="grid gap-4 px-4 pb-6"
            onSubmit={(ev) => {
                ev.preventDefault();
                if (editing)
                    form.put(update.url({ template: template.id as string }), {
                        preserveScroll: true,
                        onSuccess: onDone,
                    });
                else form.post(store.url(), { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="tp-name">{__('Name')}</Label>
                    <Input
                        id="tp-name"
                        required
                        value={form.data.name}
                        onChange={(x) => form.setData('name', x.target.value)}
                    />
                    <InputError message={e.name} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="tp-key">{__('Key')}</Label>
                    <Input
                        id="tp-key"
                        required
                        className="font-mono"
                        value={form.data.key}
                        onChange={(x) => form.setData('key', x.target.value.toLowerCase())}
                    />
                    <InputError message={e.key} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="tp-lang">{__('Language')}</Label>
                    <Select
                        value={form.data.language}
                        onValueChange={(v) => form.setData('language', v)}
                    >
                        <SelectTrigger id="tp-lang">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {languages.map((l) => (
                                <SelectItem key={l} value={l}>
                                    {__(`language.${l}`)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="tp-cat">{__('Category')}</Label>
                    <Select
                        value={form.data.category}
                        onValueChange={(v) => form.setData('category', v)}
                    >
                        <SelectTrigger id="tp-cat">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {categories.map((c) => (
                                <SelectItem key={c} value={c}>
                                    {__(`category.${c}`)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="tp-body">{__('Message')}</Label>
                <SmsComposer
                    id="tp-body"
                    value={form.data.body}
                    onChange={(v) => form.setData('body', v)}
                    variables={variables}
                    maxSegments={maxSegments}
                />
                <InputError message={e.body} />
            </div>
            <label className="flex items-center gap-2 text-sm">
                <Switch
                    checked={form.data.is_active}
                    onCheckedChange={(v) => form.setData('is_active', v)}
                />
                {__('Active')}
            </label>
            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    {__('Save')}
                </Button>
                {editing && (
                    <ConfirmDialog
                        trigger={
                            <Button
                                type="button"
                                variant="ghost"
                                className="ms-auto text-destructive"
                            >
                                <Trash2 className="size-4" />
                                {__('Delete')}
                            </Button>
                        }
                        title={__('Delete this template?')}
                        description={__('Reminders using this key will skip this language.')}
                        confirmLabel={__('Delete')}
                        onConfirm={(close) =>
                            router.delete(destroy.url({ template: template.id as string }), {
                                onFinish: () => {
                                    close();
                                    onDone();
                                },
                            })
                        }
                    />
                )}
            </div>
        </form>
    );
}
