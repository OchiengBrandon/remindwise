import { useEffect, useRef } from 'react';

export type Hotkey = {
    keys: string;
    handler: (event: KeyboardEvent) => void;
    allowInInputs?: boolean;
};

const isTyping = (target: EventTarget | null): boolean =>
    target instanceof HTMLElement &&
    (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));

/** Normalises a keyboard event to "mod+k" / "g" style (mod = ⌘ on macOS, Ctrl elsewhere). */
export function eventCombo(
    event: Pick<KeyboardEvent, 'key' | 'metaKey' | 'ctrlKey' | 'shiftKey' | 'altKey'>,
): string {
    const parts: string[] = [];
    if (event.metaKey || event.ctrlKey) parts.push('mod');
    if (event.altKey) parts.push('alt');
    if (event.shiftKey && event.key.length > 1) parts.push('shift');
    parts.push(event.key.toLowerCase());
    return parts.join('+');
}

/**
 * Global shortcuts. `keys` is a combo ("mod+k") or a two-key sequence ("g d") pressed within 1s.
 * Ignored while typing unless `allowInInputs`.
 */
export function useHotkeys(hotkeys: Hotkey[]): void {
    // Latest hotkeys in a ref so re-renders don't re-subscribe and lose a pending "g" prefix.
    const latest = useRef(hotkeys);
    latest.current = hotkeys;

    useEffect(() => {
        let pending: string | null = null;
        let timer: number | undefined;

        const onKeyDown = (event: KeyboardEvent) => {
            const combo = eventCombo(event);
            const typing = isTyping(event.target);

            const hotkeys = latest.current;

            for (const hotkey of hotkeys) {
                if (typing && !hotkey.allowInInputs) continue;
                const parts = hotkey.keys.split(' ');
                if (parts.length === 2 && pending === parts[0] && combo === parts[1]) {
                    event.preventDefault();
                    pending = null;
                    hotkey.handler(event);
                    return;
                }
                if (parts.length === 1 && combo === parts[0]) {
                    event.preventDefault();
                    hotkey.handler(event);
                    return;
                }
            }

            if (
                !typing &&
                hotkeys.some((h) => h.keys.split(' ')[0] === combo && h.keys.includes(' '))
            ) {
                pending = combo;
                window.clearTimeout(timer);
                timer = window.setTimeout(() => (pending = null), 1000);
            }
        };

        window.addEventListener('keydown', onKeyDown);
        return () => {
            window.removeEventListener('keydown', onKeyDown);
            window.clearTimeout(timer);
        };
    }, []);
}
