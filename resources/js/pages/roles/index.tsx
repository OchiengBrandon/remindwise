import { Head, Link, router } from '@inertiajs/react';
import { Copy, Lock, Pencil, Plus, ShieldCheck, Trash2, Users } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import { PermissionMatrix } from '@/components/forms/permission-matrix';
import type { MatrixValue, PermissionGroup } from '@/components/forms/permission-matrix-state';
import { changedCells } from '@/components/forms/permission-matrix-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { create, destroy, duplicate, edit, matrix } from '@/routes/roles';

type RoleRow = {
    id: number;
    name: string;
    description: string | null;
    is_locked: boolean;
    users_count: number;
    permissions: string[];
};

type Props = { roles: RoleRow[]; groups: PermissionGroup[] };

const toMatrix = (roles: RoleRow[]): MatrixValue =>
    Object.fromEntries(roles.map((r) => [String(r.id), r.permissions]));

export default function RolesIndex({ roles, groups }: Props) {
    const __ = useTrans();
    const can = useCan();
    const [view, setView] = useState<'list' | 'matrix'>('list');
    const [initial, setInitial] = useState<MatrixValue>(() => toMatrix(roles));
    const [value, setValue] = useState<MatrixValue>(() => toMatrix(roles));
    const [saving, setSaving] = useState(false);
    const manage = can('roles.manage');
    const dirty = changedCells(initial, value).size > 0;

    const saveMatrix = () => {
        const editable = Object.fromEntries(
            roles.filter((r) => !r.is_locked).map((r) => [String(r.id), value[String(r.id)] ?? []]),
        );
        setSaving(true);
        router.put(
            matrix.url(),
            { roles: editable },
            {
                preserveScroll: true,
                onSuccess: () => setInitial(value),
                onError: () => toast.error(__('Could not save permissions. Please try again.')),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <>
            <Head title={__('Roles')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={__('Roles')}
                        description={__('Decide what each role can see and do in this workspace.')}
                    />
                    <div className="flex gap-2">
                        <div
                            className="inline-flex rounded-md border p-0.5"
                            role="tablist"
                            aria-label={__('View')}
                        >
                            {(['list', 'matrix'] as const).map((mode) => (
                                <button
                                    key={mode}
                                    role="tab"
                                    aria-selected={view === mode}
                                    onClick={() => setView(mode)}
                                    className="rounded px-3 py-1.5 text-sm aria-selected:bg-accent aria-selected:font-medium"
                                >
                                    {mode === 'list' ? __('List') : __('Permission matrix')}
                                </button>
                            ))}
                        </div>
                        {manage && (
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus className="size-4" aria-hidden />
                                    {__('New role')}
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {roles.length === 0 ? (
                    <div
                        className="flex flex-col items-center gap-3 rounded-2xl border border-dashed p-10 text-center"
                        role="status"
                    >
                        <ShieldCheck className="size-10 text-muted-foreground" aria-hidden />
                        <h2 className="font-medium">{__('No roles yet')}</h2>
                        <p className="max-w-sm text-sm text-muted-foreground">
                            {__('Create a role, choose its permissions, then assign it to users.')}
                        </p>
                        {manage && (
                            <Button asChild>
                                <Link href={create()}>{__('New role')}</Link>
                            </Button>
                        )}
                    </div>
                ) : view === 'list' ? (
                    <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {roles.map((role) => (
                            <li
                                key={role.id}
                                className="flex flex-col gap-3 rounded-2xl border p-4"
                            >
                                <div className="flex items-start gap-2">
                                    <div className="min-w-0 flex-1">
                                        <h3
                                            className="flex items-center gap-1.5 truncate font-medium"
                                            title={role.name}
                                        >
                                            {role.is_locked && (
                                                <Lock
                                                    className="size-3.5 shrink-0"
                                                    aria-label={__('Locked')}
                                                />
                                            )}
                                            {role.name}
                                        </h3>
                                        {role.description && (
                                            <p className="line-clamp-2 text-sm text-muted-foreground">
                                                {role.description}
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <div className="flex flex-wrap gap-2 text-xs">
                                    <Badge variant="secondary">
                                        <Users className="size-3" aria-hidden />
                                        {__(':count users', { count: role.users_count })}
                                    </Badge>
                                    <Badge variant="outline">
                                        {__(':count permissions', {
                                            count: role.permissions.length,
                                        })}
                                    </Badge>
                                </div>
                                {manage && (
                                    <div className="mt-auto flex gap-1">
                                        <Button variant="ghost" size="sm" asChild>
                                            <Link href={edit({ role: role.id })}>
                                                <Pencil className="size-4" aria-hidden />
                                                {role.is_locked ? __('View') : __('Edit')}
                                            </Link>
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                router.post(duplicate.url({ role: role.id }))
                                            }
                                        >
                                            <Copy className="size-4" aria-hidden />
                                            {__('Duplicate')}
                                        </Button>
                                        {!role.is_locked && <DeleteRole role={role} />}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <div className="space-y-3">
                        <PermissionMatrix
                            groups={groups}
                            columns={roles.map((r) => ({
                                id: String(r.id),
                                label: r.name,
                                locked: r.is_locked,
                            }))}
                            value={value}
                            initial={initial}
                            onChange={setValue}
                            disabled={!manage}
                        />
                        {manage && (
                            <div className="sticky bottom-0 flex justify-end gap-2 border-t bg-background/90 py-3 backdrop-blur">
                                <Button
                                    variant="outline"
                                    disabled={!dirty || saving}
                                    onClick={() => setValue(initial)}
                                >
                                    {__('Discard')}
                                </Button>
                                <Button disabled={!dirty || saving} onClick={saveMatrix}>
                                    {saving ? __('Saving…') : __('Save changes')}
                                </Button>
                            </div>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

function DeleteRole({ role }: { role: RoleRow }) {
    const __ = useTrans();
    const [processing, setProcessing] = useState(false);

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className="text-destructive hover:text-destructive"
                >
                    <Trash2 className="size-4" aria-hidden />
                    {__('Delete')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{__('Delete role “:name”?', { name: role.name })}</DialogTitle>
                <DialogDescription>
                    {role.users_count > 0
                        ? __('This role is assigned to :count users. Remove it from them first.', {
                              count: role.users_count,
                          })
                        : __('This cannot be undone.')}
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">{__('Cancel')}</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        disabled={processing || role.users_count > 0}
                        onClick={() => {
                            setProcessing(true);
                            router.delete(destroy.url({ role: role.id }), {
                                onError: (errors) =>
                                    toast.error(errors.role ?? __('Could not delete the role.')),
                                onFinish: () => setProcessing(false),
                            });
                        }}
                    >
                        {__('Delete')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
