import { router, usePage } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import { useTrans } from '@/lib/i18n';
import { branch as branchRoute } from '@/routes/preferences';

/** Active branch filter for the workspace (only shown when there is more than one branch). */
export function BranchSwitcher() {
    const __ = useTrans();
    const { branch_switcher: branches } = usePage().props;

    if (!branches || !Array.isArray(branches.options) || branches.options.length < 2) return null;

    return (
        <label className="hidden items-center gap-1.5 text-sm lg:flex">
            <MapPin className="size-4 text-muted-foreground" aria-hidden />
            <span className="sr-only">{__('Branch')}</span>
            <select
                className="h-8 max-w-40 rounded-md border bg-background px-2 text-sm"
                value={branches.current ?? ''}
                onChange={(e) =>
                    router.put(
                        branchRoute.url(),
                        { branch_id: e.target.value === '' ? null : e.target.value },
                        { preserveScroll: true },
                    )
                }
            >
                <option value="">{__('All branches')}</option>
                {branches.options.map((b) => (
                    <option key={b.id} value={b.id}>
                        {b.name}
                    </option>
                ))}
            </select>
        </label>
    );
}
