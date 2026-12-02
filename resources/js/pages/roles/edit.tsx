import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Lock } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { PermissionMatrix } from '@/components/forms/permission-matrix';
import type { PermissionGroup } from '@/components/forms/permission-matrix-state';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/lib/i18n';
import { index, store, update } from '@/routes/roles';

type Role = {
    id: number;
    name: string;
    description: string | null;
    is_locked: boolean;
    permissions: string[];
};
type Props = { role: Role | null; groups: PermissionGroup[] };

export default function RoleEdit({ role, groups }: Props) {
    const __ = useTrans();
    const locked = role?.is_locked ?? false;
    const [initial] = useState(() => ({ role: role?.permissions ?? [] }));
    const form = useForm({
        name: role?.name ?? '',
        description: role?.description ?? '',
        permissions: role?.permissions ?? [],
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        if (role) form.put(update.url({ role: role.id }));
        else form.post(store.url());
    };

    const title = role ? (locked ? role.name : __('Edit role')) : __('New role');

    return (
        <>
            <Head title={title} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex items-start gap-3">
                    <Button variant="ghost" size="icon" asChild>
                        <Link href={index()} aria-label={__('Back to roles')}>
                            <ArrowLeft className="size-4" />
                        </Link>
                    </Button>
                    <Heading
                        title={title}
                        description={__('Name the role and choose exactly what it may do.')}
                    />
                </div>

                {locked && (
                    <p
                        className="flex items-center gap-2 rounded-md border bg-muted/40 p-3 text-sm"
                        role="note"
                    >
                        <Lock className="size-4" aria-hidden />
                        {__(
                            'This role is locked by the business pack and cannot be changed. Duplicate it to customise.',
                        )}
                    </p>
                )}

                <div className="grid max-w-2xl gap-4 md:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="name">
                            {__('Name')} <span className="text-destructive">*</span>
                        </Label>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            required
                            maxLength={100}
                            disabled={locked}
                            aria-invalid={form.errors.name !== undefined}
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="description">{__('Description')}</Label>
                        <Input
                            id="description"
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            maxLength={255}
                            disabled={locked}
                        />
                        <InputError message={form.errors.description} />
                    </div>
                </div>

                <PermissionMatrix
                    groups={groups}
                    columns={[{ id: 'role', label: form.data.name || __('This role'), locked }]}
                    value={{ role: form.data.permissions }}
                    initial={initial}
                    onChange={(next) => form.setData('permissions', next.role ?? [])}
                />
                <InputError message={form.errors.permissions} />

                {!locked && (
                    <div className="sticky bottom-0 flex justify-end gap-2 border-t bg-background/90 py-3 backdrop-blur">
                        <Button variant="outline" asChild>
                            <Link href={index()}>{__('Cancel')}</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? __('Saving…') : __('Save role')}
                        </Button>
                    </div>
                )}
            </form>
        </>
    );
}
