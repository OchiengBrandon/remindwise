import { usePage } from '@inertiajs/react';

/** Whether a workspace feature flag is on (spec 02 §4). The server enforces it regardless. */
export function useFeature(): (feature: string) => boolean {
    const { features } = usePage().props;
    const active = new Set(features ?? []);

    return (feature) => active.has(feature);
}
