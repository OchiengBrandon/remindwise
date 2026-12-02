import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { diffRows, formatValue } from './audit-diff-state';

/** old → new comparison of audited attributes, with the raw JSON on demand (spec 23 §3). */
export function AuditDiff({
    old: oldValues,
    new: newValues,
}: {
    old: Record<string, unknown>;
    new: Record<string, unknown>;
}) {
    const __ = useTrans();
    const [raw, setRaw] = useState(false);
    const rows = diffRows(oldValues, newValues);

    if (rows.length === 0) {
        return <p className="text-sm text-muted-foreground">{__('No field changes recorded.')}</p>;
    }

    return (
        <div className="space-y-2">
            <div className="overflow-x-auto rounded-md border">
                <table className="w-full text-xs">
                    <thead className="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th scope="col" className="p-2 text-start font-medium">
                                {__('Field')}
                            </th>
                            <th scope="col" className="p-2 text-start font-medium">
                                {__('Before')}
                            </th>
                            <th scope="col" className="p-2 text-start font-medium">
                                {__('After')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.key} className="border-t align-top">
                                <th scope="row" className="p-2 text-start font-mono font-normal">
                                    {row.key}
                                </th>
                                <td
                                    className={cn(
                                        'p-2 font-mono break-all whitespace-pre-wrap',
                                        row.kind !== 'added' &&
                                            'bg-red-50 text-red-900 dark:bg-red-500/10 dark:text-red-200',
                                    )}
                                >
                                    {formatValue(row.before)}
                                </td>
                                <td
                                    className={cn(
                                        'p-2 font-mono break-all whitespace-pre-wrap',
                                        row.kind !== 'removed' &&
                                            'bg-emerald-50 text-emerald-900 dark:bg-emerald-500/10 dark:text-emerald-200',
                                    )}
                                >
                                    {formatValue(row.after)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <button
                type="button"
                className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                aria-expanded={raw}
                onClick={() => setRaw(!raw)}
            >
                <ChevronDown
                    className={cn('size-3 transition-transform', raw && 'rotate-180')}
                    aria-hidden
                />
                {__('Raw JSON')}
            </button>
            {raw && (
                <pre className="max-h-64 overflow-auto rounded-md bg-muted p-2 text-xs">
                    {JSON.stringify({ old: oldValues, new: newValues }, null, 2)}
                </pre>
            )}
        </div>
    );
}
