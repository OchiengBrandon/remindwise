import { usePage } from '@inertiajs/react';
import type { CurrentTenant } from '@/types/tenancy';

/** Active workspace (null outside one). */
export function useTenant(): CurrentTenant | null {
    return usePage().props.tenant ?? null;
}

/** Selected branch id (null = all branches the member may see) and the options. */
export function useBranch(): { current: string | null; options: { id: string; name: string }[] } {
    return usePage().props.branch_switcher ?? { current: null, options: [] };
}
