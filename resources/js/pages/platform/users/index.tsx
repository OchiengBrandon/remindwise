import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ShieldCheck, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { formatLastActive } from '@/components/browser-sessions';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useTrans } from '@/lib/i18n';
import { store, update } from '@/routes/platform/operators';

type Operator = {
    id: string;
    name: string;
    email: string;
    role: string;
    status: 'active' | 'disabled';
    two_factor: boolean;
    last_login_at: string | null;
    is_me: boolean;
};

export default function PlatformUsers({
    operators,
    roles,
}: {
    operators: Operator[];
    roles: string[];
}) {
    const __ = useTrans();
    const { locale } = usePage().props;
    const [adding, setAdding] = useState(false);

    const change = (op: Operator, data: { role: string; status: string }) =>
        router.put(update.url({ operator: op.id }), data, {
            preserveScroll: true,
            onError: (errors) =>
                toast.error(
                    Object.values(errors)[0] ?? __('Something went wrong. Please try again.'),
                ),
        });

    return (
        <>
            <Head title={__('Platform users')} />
            <div className="flex flex-col gap-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={__('Platform users')}
                        description={__(
                            'Operators who run this installation and what they may do.',
                        )}
                    />
                    <Button onClick={() => setAdding(true)}>
                        <UserPlus className="size-4" aria-hidden />
                        {__('Add platform user')}
                    </Button>
                </div>
                <div className="overflow-x-auto rounded-3xl border border-border/70 bg-card dark:border-transparent">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                <th scope="col" className="p-3 text-start font-medium">
                                    {__('Name')}
                                </th>
                                <th scope="col" className="p-3 text-start font-medium">
                                    {__('Role')}
                                </th>
                                <th scope="col" className="p-3 text-start font-medium">
                                    {__('Status')}
                                </th>
                                <th scope="col" className="p-3 text-start font-medium">
                                    {__('Last sign-in')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {operators.map((op) => (
                                <tr key={op.id} className="border-t">
                                    <td className="p-3">
                                        <div className="flex items-center gap-2 font-medium">
                                            {op.name}
                                            {op.two_factor && (
                                                <ShieldCheck
                                                    className="size-4 text-emerald-600"
                                                    aria-label={__('Two-factor enabled')}
                                                />
                                            )}
                                            {op.is_me && (
                                                <Badge variant="secondary">{__('You')}</Badge>
                                            )}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {op.email}
                                        </div>
                                    </td>
                                    <td className="p-3">
                                        <select
                                            aria-label={__('Role for :name', { name: op.name })}
                                            disabled={op.is_me}
                                            className="h-8 rounded-full border bg-background px-3 text-sm"
                                            value={op.role}
                                            onChange={(e) =>
                                                change(op, {
                                                    role: e.target.value,
                                                    status: op.status,
                                                })
                                            }
                                        >
                                            {roles.map((r) => (
                                                <option key={r} value={r}>
                                                    {__(`platform_role.${r}`)}
                                                </option>
                                            ))}
                                        </select>
                                    </td>
                                    <td className="p-3">
                                        <select
                                            aria-label={__('Status for :name', { name: op.name })}
                                            disabled={op.is_me}
                                            className="h-8 rounded-full border bg-background px-3 text-sm"
                                            value={op.status}
                                            onChange={(e) =>
                                                change(op, {
                                                    role: op.role,
                                                    status: e.target.value,
                                                })
                                            }
                                        >
                                            <option value="active">{__('Active')}</option>
                                            <option value="disabled">{__('Disabled')}</option>
                                        </select>
                                    </td>
                                    <td className="p-3 text-muted-foreground">
                                        {op.last_login_at
                                            ? formatLastActive(op.last_login_at, locale)
                                            : __('Never')}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
            <Sheet open={adding} onOpenChange={setAdding}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-md">
                    {adding && <AddOperator roles={roles} onDone={() => setAdding(false)} />}
                </SheetContent>
            </Sheet>
        </>
    );
}

function AddOperator({ roles, onDone }: { roles: string[]; onDone: () => void }) {
    const __ = useTrans();
    const form = useForm({
        name: '',
        email: '',
        role: roles[1] ?? roles[0] ?? '',
        password: '',
        password_confirmation: '',
    });

    return (
        <form
            className="flex h-full flex-col"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(store.url(), { onSuccess: onDone });
            }}
        >
            <SheetHeader>
                <SheetTitle>{__('Add platform user')}</SheetTitle>
                <SheetDescription>
                    {__(
                        'Share the password securely; they should enable two-factor authentication after signing in.',
                    )}
                </SheetDescription>
            </SheetHeader>
            <div className="grid gap-4 px-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="op-name">{__('Name')}</Label>
                    <Input
                        id="op-name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        required
                    />
                    <InputError message={form.errors.name} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="op-email">{__('Email')}</Label>
                    <Input
                        id="op-email"
                        type="email"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        required
                    />
                    <InputError message={form.errors.email} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="op-role">{__('Role')}</Label>
                    <select
                        id="op-role"
                        className="h-9 rounded-full border bg-background px-3 text-sm"
                        value={form.data.role}
                        onChange={(e) => form.setData('role', e.target.value)}
                    >
                        {roles.map((r) => (
                            <option key={r} value={r}>
                                {__(`platform_role.${r}`)}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="op-password">{__('Password')}</Label>
                    <PasswordInput
                        id="op-password"
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        autoComplete="new-password"
                        required
                    />
                    <InputError message={form.errors.password} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="op-password2">{__('Confirm password')}</Label>
                    <PasswordInput
                        id="op-password2"
                        value={form.data.password_confirmation}
                        onChange={(e) => form.setData('password_confirmation', e.target.value)}
                        autoComplete="new-password"
                        required
                    />
                </div>
            </div>
            <SheetFooter className="mt-auto flex-row justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {__('Cancel')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {__('Add')}
                </Button>
            </SheetFooter>
        </form>
    );
}
