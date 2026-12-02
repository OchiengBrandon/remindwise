import { router } from '@inertiajs/react';
import type { RequestPayload, VisitOptions } from '@inertiajs/core';
import { useState } from 'react';

/**
 * Optimistic updates around an Inertia request: apply `next` immediately, revert to the previous
 * value if the request fails (spec 18 §3 optimistic row updates).
 */
export function useOptimisticVisit<T>(initial: T) {
    const [value, setValue] = useState<T>(initial);
    const [pending, setPending] = useState(false);

    const submit = (
        method: 'post' | 'put' | 'patch' | 'delete',
        url: string,
        data: RequestPayload,
        next: T,
        options: VisitOptions = {},
    ) => {
        const previous = value;
        setValue(next);
        setPending(true);
        router.visit(url, {
            method,
            data,
            preserveScroll: true,
            preserveState: true,
            ...options,
            onError: (errors) => {
                setValue(previous);
                options.onError?.(errors);
            },
            onFinish: (visit) => {
                setPending(false);
                options.onFinish?.(visit);
            },
        });
    };

    return { value, setValue, pending, submit };
}
