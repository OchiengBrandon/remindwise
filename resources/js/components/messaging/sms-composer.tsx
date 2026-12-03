import { useEffect, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Textarea } from '@/components/ui/textarea';
import { useDebounce } from '@/hooks/use-debounce';
import { useTrans } from '@/lib/i18n';
import { analyseSms } from '@/lib/segments';
import { cn } from '@/lib/utils';
import { preview } from '@/routes/templates';

export type Variable = { path: string; sample: string };

/** Body editor with variable chips, a live segment meter and a rendered preview (spec 08 §4). */
export function SmsComposer({
    id,
    value,
    onChange,
    variables,
    maxSegments = 3,
    showPreview = true,
}: {
    id: string;
    value: string;
    onChange: (v: string) => void;
    variables: Variable[];
    maxSegments?: number;
    showPreview?: boolean;
}) {
    const __ = useTrans();
    const ref = useRef<HTMLTextAreaElement>(null);
    const body = useDebounce(value, 400);
    const [rendered, setRendered] = useState<{ rendered: string; unknown: string[] } | null>(null);
    const info = analyseSms(rendered?.rendered ?? value);

    useEffect(() => {
        if (!showPreview || body.trim() === '' || !body.includes('{{')) {
            setRendered(null);
            return;
        }
        const ctrl = new AbortController();
        const token =
            document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ??
            decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        fetch(preview.url(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': token,
            },
            body: JSON.stringify({ body }),
            signal: ctrl.signal,
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((d) => d && setRendered({ rendered: d.rendered, unknown: d.unknown }))
            .catch(() => undefined);
        return () => ctrl.abort();
    }, [body, showPreview]);

    const insert = (path: string) => {
        const el = ref.current;
        const token = `{{${path}}}`;
        if (!el) return onChange(value + token);
        const start = el.selectionStart ?? value.length;
        const next = value.slice(0, start) + token + value.slice(el.selectionEnd ?? start);
        onChange(next);
        requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(start + token.length, start + token.length);
        });
    };

    return (
        <div className="grid gap-2">
            <Textarea
                id={id}
                ref={ref}
                rows={5}
                value={value}
                onChange={(e) => onChange(e.target.value)}
            />
            <div className="flex flex-wrap items-center gap-2 text-xs">
                <Badge variant={info.segments > maxSegments ? 'destructive' : 'outline'}>
                    {__(':n SMS', { n: info.segments })}
                </Badge>
                <span className="text-muted-foreground">
                    {__(':length characters · :remaining left', {
                        length: info.length,
                        remaining: info.remaining,
                    })}{' '}
                    · {info.encoding}
                </span>
                {info.offending.length > 0 && (
                    <span className="text-warning-foreground">
                        {__('Special characters make each SMS shorter: :chars', {
                            chars: info.offending.slice(0, 5).join(' '),
                        })}
                    </span>
                )}
            </div>
            {variables.length > 0 && (
                <div className="flex flex-wrap gap-1" aria-label={__('Insert variable')}>
                    {variables.map((v) => (
                        <button
                            key={v.path}
                            type="button"
                            title={v.sample}
                            onClick={() => insert(v.path)}
                            className="rounded-full border px-2 py-0.5 font-mono text-[11px] hover:bg-accent"
                        >
                            {v.path}
                        </button>
                    ))}
                </div>
            )}
            {rendered && (
                <div
                    className={cn(
                        'rounded-2xl border bg-muted/40 p-3 text-sm whitespace-pre-wrap',
                        rendered.unknown.length > 0 && 'border-warning',
                    )}
                >
                    <div className="mb-1 text-xs text-muted-foreground">
                        {__('Preview with sample data')}
                    </div>
                    {rendered.rendered}
                    {rendered.unknown.length > 0 && (
                        <div className="mt-2 text-xs text-destructive">
                            {__('Unknown variables: :list', { list: rendered.unknown.join(', ') })}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
