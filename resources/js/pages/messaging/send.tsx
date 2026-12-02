import { Head, router } from '@inertiajs/react';
import { Send, X } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/layout/page-header';
import { SmsComposer, type Variable } from '@/components/messaging/sms-composer';
import { PersonPicker, type PickedPerson } from '@/components/records/person-picker';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { GROUP_PREFIX, useAudienceLabel } from '@/lib/audience';
import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';
import { review as reviewRoute, store } from '@/routes/send';

type Template = { key: string; name: string; category: string; body: string };
type Review = {
    people: number;
    numbers: number;
    will_send: number;
    skipped: Record<string, number>;
    segments: number;
    sample: string;
};
const FREE = '__free';

/** Parses pasted numbers: one per line, or separated by commas / spaces. */
export function parseNumbers(text: string): string[] {
    return text
        .split(/[\n,;]+/)
        .map((n) => n.trim())
        .filter(Boolean);
}

export default function SendPage({
    templates,
    audiences,
    categories,
    variables,
    max_segments,
    preselected,
    group_names,
    preset_audience,
}: {
    templates: Template[];
    audiences: string[];
    categories: string[];
    variables: Variable[];
    max_segments: number;
    preselected: PickedPerson[];
    group_names: Record<string, string>;
    preset_audience: string | null;
}) {
    const __ = useTrans();
    const term = useTerm();
    const audienceLabel = useAudienceLabel(group_names);
    const [mode, setMode] = useState<'people' | 'audience' | 'numbers'>(
        preset_audience ? 'audience' : 'people',
    );
    const [people, setPeople] = useState<PickedPerson[]>(preselected);
    const [audience, setAudience] = useState(preset_audience ?? audiences[0] ?? 'all_people');
    const [numbers, setNumbers] = useState('');
    const [templateKey, setTemplateKey] = useState(FREE);
    const [body, setBody] = useState('');
    const [category, setCategory] = useState(categories[0] ?? 'transactional');
    const [scheduledFor, setScheduledFor] = useState('');
    const [review, setReview] = useState<Review | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const payload = () => ({
        audience: mode === 'audience' ? audience : 'selected',
        person_ids: mode === 'people' ? people.map((p) => p.id) : [],
        numbers: mode === 'numbers' ? parseNumbers(numbers) : [],
        category,
        body: templateKey === FREE ? body : null,
        template_key: templateKey === FREE ? null : templateKey,
        scheduled_for: scheduledFor ? new Date(scheduledFor).toISOString() : null,
    });

    const doReview = async () => {
        setBusy(true);
        setError(null);
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        try {
            const r = await fetch(reviewRoute.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': token,
                },
                body: JSON.stringify(payload()),
            });
            const data = await r.json();
            if (!r.ok)
                setError(
                    Object.values((data.errors ?? {}) as Record<string, string[]>).flat()[0] ??
                        data.message,
                );
            else setReview(data as Review);
        } catch {
            setError(__('Could not reach the server. Try again.'));
        } finally {
            setBusy(false);
        }
    };

    const send = () =>
        router.post(store.url(), payload(), {
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    const invalidate = () => setReview(null);

    return (
        <>
            <Head title={__('Send SMS')} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Send SMS')}
                    description={__(
                        'Pick recipients, write or choose a message, review, then send now or later.',
                    )}
                />

                <Card className="gap-3 py-4">
                    <CardHeader className="px-4">
                        <CardTitle className="text-base">1. {__('Recipients')}</CardTitle>
                    </CardHeader>
                    <CardContent className="px-4">
                        <Tabs
                            value={mode}
                            onValueChange={(v) => {
                                setMode(v as typeof mode);
                                invalidate();
                            }}
                        >
                            <TabsList>
                                <TabsTrigger value="people">{term('person', true)}</TabsTrigger>
                                {audiences.length > 0 && (
                                    <TabsTrigger value="audience">{__('Group')}</TabsTrigger>
                                )}
                                <TabsTrigger value="numbers">{__('Phone numbers')}</TabsTrigger>
                            </TabsList>
                            <TabsContent value="people" className="grid gap-2">
                                <PersonPicker
                                    value={null}
                                    onChange={(p) => {
                                        setPeople((list) =>
                                            list.some((x) => x.id === p.id) ? list : [...list, p],
                                        );
                                        invalidate();
                                    }}
                                />
                                <div className="flex flex-wrap gap-1">
                                    {people.map((p) => (
                                        <Badge key={p.id} variant="secondary" className="gap-1">
                                            {p.name}
                                            <button
                                                type="button"
                                                aria-label={__('Remove :name', { name: p.name })}
                                                onClick={() => {
                                                    setPeople(people.filter((x) => x.id !== p.id));
                                                    invalidate();
                                                }}
                                            >
                                                <X className="size-3" />
                                            </button>
                                        </Badge>
                                    ))}
                                </div>
                            </TabsContent>
                            <TabsContent value="audience">
                                <Select
                                    value={audience}
                                    onValueChange={(v) => {
                                        setAudience(v);
                                        invalidate();
                                    }}
                                >
                                    <SelectTrigger aria-label={__('Group')}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {audiences
                                            .filter((a) => !a.startsWith(GROUP_PREFIX))
                                            .map((a) => (
                                                <SelectItem key={a} value={a}>
                                                    {audienceLabel(a)}
                                                </SelectItem>
                                            ))}
                                        {audiences.some((a) => a.startsWith(GROUP_PREFIX)) && (
                                            <SelectGroup>
                                                <SelectLabel>{__('Groups')}</SelectLabel>
                                                {audiences
                                                    .filter((a) => a.startsWith(GROUP_PREFIX))
                                                    .map((a) => (
                                                        <SelectItem key={a} value={a}>
                                                            {audienceLabel(a)}
                                                        </SelectItem>
                                                    ))}
                                            </SelectGroup>
                                        )}
                                    </SelectContent>
                                </Select>
                            </TabsContent>
                            <TabsContent value="numbers">
                                <Textarea
                                    rows={4}
                                    placeholder={'0712345678\n0722000111'}
                                    aria-label={__('Phone numbers')}
                                    value={numbers}
                                    onChange={(e) => {
                                        setNumbers(e.target.value);
                                        invalidate();
                                    }}
                                />
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {__(':count numbers', { count: parseNumbers(numbers).length })}
                                </p>
                            </TabsContent>
                        </Tabs>
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader className="px-4">
                        <CardTitle className="text-base">2. {__('Message')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-3 px-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="s-template">{__('Template')}</Label>
                                <Select
                                    value={templateKey}
                                    onValueChange={(v) => {
                                        setTemplateKey(v);
                                        const t = templates.find((x) => x.key === v);
                                        if (t) setCategory(t.category);
                                        invalidate();
                                    }}
                                >
                                    <SelectTrigger id="s-template">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={FREE}>{__('Write my own')}</SelectItem>
                                        {templates.map((t) => (
                                            <SelectItem key={t.key} value={t.key}>
                                                {t.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="s-category">{__('Category')}</Label>
                                <Select
                                    value={category}
                                    onValueChange={(v) => {
                                        setCategory(v);
                                        invalidate();
                                    }}
                                >
                                    <SelectTrigger id="s-category">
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
                        {templateKey === FREE ? (
                            <SmsComposer
                                id="s-body"
                                value={body}
                                onChange={(v) => {
                                    setBody(v);
                                    invalidate();
                                }}
                                variables={variables}
                                maxSegments={max_segments}
                            />
                        ) : (
                            <p className="rounded-md bg-muted/40 p-3 text-sm whitespace-pre-wrap">
                                {templates.find((t) => t.key === templateKey)?.body}
                            </p>
                        )}
                        <div className="grid gap-1.5 sm:max-w-xs">
                            <Label htmlFor="s-when">{__('Send later (optional)')}</Label>
                            <Input
                                id="s-when"
                                type="datetime-local"
                                value={scheduledFor}
                                onChange={(e) => {
                                    setScheduledFor(e.target.value);
                                    invalidate();
                                }}
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader className="px-4">
                        <CardTitle className="text-base">3. {__('Review')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-3 px-4">
                        {error && <p className="text-sm text-destructive">{error}</p>}
                        {review ? (
                            <div className="grid gap-2 text-sm">
                                <p className="text-lg font-semibold">
                                    {__(
                                        ':count will receive the message (:segments SMS in total).',
                                        { count: review.will_send, segments: review.segments },
                                    )}
                                </p>
                                <ul className="text-muted-foreground">
                                    {Object.entries(review.skipped)
                                        .filter(([, n]) => n > 0)
                                        .map(([reason, n]) => (
                                            <li key={reason}>
                                                {__(`skip.${reason}`, { count: n })}
                                            </li>
                                        ))}
                                </ul>
                                {review.sample && (
                                    <p className="rounded-md border bg-muted/40 p-3 whitespace-pre-wrap">
                                        {review.sample}
                                    </p>
                                )}
                                <Button onClick={send} disabled={busy || review.will_send === 0}>
                                    <Send className="size-4" />
                                    {scheduledFor
                                        ? __('Schedule :count messages', {
                                              count: review.will_send,
                                          })
                                        : __('Send :count messages now', {
                                              count: review.will_send,
                                          })}
                                </Button>
                            </div>
                        ) : (
                            <Button
                                variant="outline"
                                onClick={doReview}
                                disabled={busy || (templateKey === FREE && body.trim() === '')}
                            >
                                {busy ? __('Checking…') : __('Review recipients')}
                            </Button>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
