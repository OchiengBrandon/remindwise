import { Checkbox } from '@/components/ui/checkbox';
import { Switch } from '@/components/ui/switch';
import { useTrans } from '@/lib/i18n';

export type BranchOption = { id: string; name: string; code: string };

/** Roles + branch access pickers shared by invite and edit-member forms. */
export function AccessFields({
    roles,
    branches,
    selectedRoles,
    allBranches,
    branchIds,
    onRoles,
    onAllBranches,
    onBranchIds,
    errors,
}: {
    roles: string[];
    branches: BranchOption[];
    selectedRoles: string[];
    allBranches: boolean;
    branchIds: string[];
    onRoles: (roles: string[]) => void;
    onAllBranches: (all: boolean) => void;
    onBranchIds: (ids: string[]) => void;
    errors: Partial<Record<string, string>>;
}) {
    const __ = useTrans();
    const toggle = (list: string[], value: string, on: boolean) =>
        on ? [...new Set([...list, value])] : list.filter((item) => item !== value);

    return (
        <>
            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">{__('Roles')}</legend>
                {roles.length === 0 && (
                    <p className="text-sm text-muted-foreground">{__('Create a role first.')}</p>
                )}
                <div className="grid gap-2 sm:grid-cols-2">
                    {roles.map((role) => (
                        <label key={role} className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={selectedRoles.includes(role)}
                                onCheckedChange={(v) =>
                                    onRoles(toggle(selectedRoles, role, v === true))
                                }
                            />
                            {role}
                        </label>
                    ))}
                </div>
                {errors.roles && <p className="text-sm text-destructive">{errors.roles}</p>}
            </fieldset>

            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">{__('Branch access')}</legend>
                <label className="flex items-center gap-2 text-sm">
                    <Switch checked={allBranches} onCheckedChange={onAllBranches} />
                    {__('All branches')}
                </label>
                {!allBranches && (
                    <div className="grid gap-2 sm:grid-cols-2">
                        {branches.map((branch) => (
                            <label key={branch.id} className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={branchIds.includes(branch.id)}
                                    onCheckedChange={(v) =>
                                        onBranchIds(toggle(branchIds, branch.id, v === true))
                                    }
                                />
                                {branch.name}{' '}
                                <span className="text-muted-foreground">({branch.code})</span>
                            </label>
                        ))}
                    </div>
                )}
                {errors.branch_ids && (
                    <p className="text-sm text-destructive">{errors.branch_ids}</p>
                )}
            </fieldset>
        </>
    );
}
