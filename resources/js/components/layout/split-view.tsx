import { useRef, useState } from 'react';
import { useIsMobile } from '@/hooks/use-mobile';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export function clampPane(percent: number, min = 20, max = 70): number {
    return Math.min(max, Math.max(min, percent));
}

/**
 * List on the left, detail on the right with a draggable (and keyboard-resizable) divider
 * (Inbox, Outbox, Runs). On phones only one pane shows: the detail when `showDetail`.
 */
export function SplitView({
    list,
    detail,
    showDetail,
    initial = 38,
}: {
    list: React.ReactNode;
    detail: React.ReactNode;
    showDetail: boolean;
    initial?: number;
}) {
    const __ = useTrans();
    const mobile = useIsMobile();
    const container = useRef<HTMLDivElement>(null);
    const [size, setSize] = useState(initial);

    if (mobile) {
        return <div className="min-h-0 flex-1">{showDetail ? detail : list}</div>;
    }

    const onPointerMove = (event: React.PointerEvent) => {
        if (!(event.buttons & 1) || !container.current) return;
        const rect = container.current.getBoundingClientRect();
        setSize(clampPane(((event.clientX - rect.left) / rect.width) * 100));
    };

    return (
        <div ref={container} className="flex min-h-0 flex-1">
            <div className="min-w-0 overflow-auto border-e" style={{ width: `${size}%` }}>
                {list}
            </div>
            <div
                role="separator"
                aria-orientation="vertical"
                aria-label={__('Resize panes')}
                aria-valuenow={Math.round(size)}
                aria-valuemin={20}
                aria-valuemax={70}
                tabIndex={0}
                className={cn(
                    'w-1.5 shrink-0 cursor-col-resize bg-transparent hover:bg-primary/30 focus-visible:bg-primary/40 focus-visible:outline-none',
                )}
                onPointerDown={(e) => (e.target as HTMLElement).setPointerCapture(e.pointerId)}
                onPointerMove={onPointerMove}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowLeft') setSize((s) => clampPane(s - 2));
                    if (e.key === 'ArrowRight') setSize((s) => clampPane(s + 2));
                }}
            />
            <div className="min-w-0 flex-1 overflow-auto">{detail}</div>
        </div>
    );
}
