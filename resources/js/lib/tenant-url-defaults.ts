import { setUrlDefaults } from '@/wayfinder';

let currentTenantSlug: string | undefined;

/** Keeps Wayfinder's `{tenant}` URL default in sync with the active workspace. */
export function syncTenantUrlDefaults(tenant: { slug: string } | null | undefined): void {
    currentTenantSlug = tenant?.slug;
}

setUrlDefaults(() => (currentTenantSlug ? { tenant: currentTenantSlug } : {}));
