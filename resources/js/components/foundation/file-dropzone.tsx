import { usePage } from '@inertiajs/react';
import { FileIcon, RotateCw, Upload, X } from 'lucide-react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { formatBytes, matchesAccept } from '@/lib/format/files';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type DropzoneItem = {
    id: string;
    file: File;
    progress: number;
    status: 'queued' | 'uploading' | 'done' | 'error';
    error?: string;
    preview?: string;
};

/**
 * Drag & drop / paste / browse uploads with type and size validation, per-file progress,
 * retry and image previews. `upload` performs the transfer and reports progress (spec 23 §1).
 */
export function FileDropzone({
    accept,
    maxSizeBytes,
    multiple = true,
    upload,
    onUploaded,
    label,
    disabled,
}: {
    accept?: string;
    maxSizeBytes: number;
    multiple?: boolean;
    upload: (file: File, onProgress: (percent: number) => void) => Promise<unknown>;
    onUploaded?: (file: File, result: unknown) => void;
    label?: string;
    disabled?: boolean;
}) {
    const __ = useTrans();
    const { locale } = usePage().props;
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const [items, setItems] = useState<DropzoneItem[]>([]);
    const [dragging, setDragging] = useState(false);

    const patch = (itemId: string, update: Partial<DropzoneItem>) =>
        setItems((list) => list.map((i) => (i.id === itemId ? { ...i, ...update } : i)));

    const start = useCallback(
        (item: DropzoneItem) => {
            patch(item.id, { status: 'uploading', progress: 0, error: undefined });
            upload(item.file, (progress) => patch(item.id, { progress }))
                .then((result) => {
                    patch(item.id, { status: 'done', progress: 100 });
                    onUploaded?.(item.file, result);
                })
                .catch((e: unknown) =>
                    patch(item.id, {
                        status: 'error',
                        error: e instanceof Error ? e.message : __('Upload failed'),
                    }),
                );
        },
        [upload, onUploaded, __],
    );

    const add = (files: File[]) => {
        const chosen = multiple ? files : files.slice(0, 1);
        const next = chosen.map((file): DropzoneItem => {
            const base = {
                id: `${file.name}-${file.size}-${Math.random().toString(36).slice(2)}`,
                file,
                progress: 0,
                preview: file.type.startsWith('image/') ? URL.createObjectURL(file) : undefined,
            };
            if (!matchesAccept(file, accept))
                return { ...base, status: 'error', error: __('This file type is not allowed.') };
            if (file.size > maxSizeBytes)
                return {
                    ...base,
                    status: 'error',
                    error: __('File is larger than :size.', {
                        size: formatBytes(maxSizeBytes, locale),
                    }),
                };
            return { ...base, status: 'queued' };
        });
        setItems((list) => (multiple ? [...list, ...next] : next));
        next.filter((i) => i.status === 'queued').forEach(start);
    };

    useEffect(() => () => items.forEach((i) => i.preview && URL.revokeObjectURL(i.preview)), []); // eslint-disable-line react-hooks/exhaustive-deps -- revoke previews on unmount only

    return (
        <div className="grid gap-2">
            <div
                role="button"
                tabIndex={disabled ? -1 : 0}
                aria-labelledby={`${id}-label`}
                aria-disabled={disabled}
                onClick={() => !disabled && input.current?.click()}
                onKeyDown={(e) =>
                    (e.key === 'Enter' || e.key === ' ') &&
                    !disabled &&
                    (e.preventDefault(), input.current?.click())
                }
                onDragOver={(e) => {
                    e.preventDefault();
                    setDragging(true);
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={(e) => {
                    e.preventDefault();
                    setDragging(false);
                    if (!disabled) add([...e.dataTransfer.files]);
                }}
                onPaste={(e) => !disabled && add([...e.clipboardData.files])}
                className={cn(
                    'flex cursor-pointer flex-col items-center gap-2 rounded-2xl border-2 border-dashed p-6 text-center text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                    dragging ? 'border-primary bg-primary/5' : 'hover:bg-accent/40',
                    disabled && 'cursor-not-allowed opacity-50',
                )}
            >
                <Upload className="size-6 text-muted-foreground" aria-hidden />
                <span id={`${id}-label`} className="font-medium">
                    {label ?? __('Drop files here, paste, or click to browse')}
                </span>
                <span className="text-xs text-muted-foreground">
                    {__('Max :size per file', { size: formatBytes(maxSizeBytes, locale) })}
                </span>
                <input
                    ref={input}
                    type="file"
                    hidden
                    accept={accept}
                    multiple={multiple}
                    onChange={(e) => {
                        add([...(e.target.files ?? [])]);
                        e.target.value = '';
                    }}
                />
            </div>
            {items.length > 0 && (
                <ul className="grid gap-2" aria-live="polite">
                    {items.map((item) => (
                        <li
                            key={item.id}
                            className="flex items-center gap-3 rounded-md border p-2 text-sm"
                        >
                            {item.preview ? (
                                <img
                                    src={item.preview}
                                    alt=""
                                    width={36}
                                    height={36}
                                    loading="lazy"
                                    className="size-9 rounded object-cover"
                                />
                            ) : (
                                <FileIcon className="size-5 text-muted-foreground" aria-hidden />
                            )}
                            <div className="min-w-0 flex-1">
                                <p className="truncate" title={item.file.name}>
                                    {item.file.name}
                                </p>
                                {item.status === 'error' ? (
                                    <p className="text-xs text-destructive">{item.error}</p>
                                ) : (
                                    <Progress
                                        value={item.progress}
                                        className="mt-1 h-1.5"
                                        aria-label={__('Upload progress')}
                                    />
                                )}
                            </div>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {formatBytes(item.file.size, locale)}
                            </span>
                            {item.status === 'error' &&
                                matchesAccept(item.file, accept) &&
                                item.file.size <= maxSizeBytes && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={__('Retry')}
                                        onClick={() => start(item)}
                                    >
                                        <RotateCw className="size-4" />
                                    </Button>
                                )}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={__('Remove :item', { item: item.file.name })}
                                onClick={() =>
                                    setItems((list) => list.filter((i) => i.id !== item.id))
                                }
                            >
                                <X className="size-4" />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
