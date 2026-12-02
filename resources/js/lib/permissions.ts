import { usePage } from '@inertiajs/react';

/** Permission-aware UI helper. The server authorises every action regardless. */
export function useCan(): (permission: string) => boolean {
    const { can } = usePage().props;
    const granted = new Set(can ?? []);

    return (permission) => granted.has(permission);
}
