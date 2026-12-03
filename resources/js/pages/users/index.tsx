import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Mail,
    MoreHorizontal,
    RotateCw,
    ShieldCheck,
    UserPlus,
    Users as UsersIcon,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { formatLastActive } from '@/components/browser-sessions';
import { ConfirmDialog } from '@/components/confirm-dialog';
import type { BranchOption } from '@/components/forms/access-fields';
import { AccessFields } from '@/components/forms/access-fields';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
import {
    destroy as revokeInvitation,
    resend,
    store as storeInvitation,
} from '@/routes/invitations';
import { disable, enable, update } from '@/routes/users';

type Member = {
    id: string;
    user_id: string;
    name: string;
    email: string;
    title: string | null;
    is_owner: boolean;
    status: 'active' | 'disabled' | 'invited';
    roles: string[];
    branch_ids: string[] | null;
    last_active_at: string | null;
    two_factor: boolean;
    is_me: boolean;
};

type Invitation = {
    id: string;
    email: string;
    roles: string[];
    branch_ids: string[] | null;
    state: 'pending' | 'expired';
    expires_at: string;
    send_count: number;
};

type Props = {
    members: Member[];
    invitations: Invitation[];
    roles: string[];
    branches: BranchOption[];
};

export default function UsersIndex({ members, invitations, roles, branches }: Props) {
    const __ = useTrans();
    const { locale } = usePage().props;
    const [inviting, setInviting] = useState(false);
    const [editing, setEditing] = useState<Member | null>(null);
    const branchName = (id: string) => branches.find((b) => b.id === id)?.name ?? id;

    const post = (url: string) =>
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onError: (errors) =>
                    toast.error(
                        Object.values(errors)[0] ?? __('Something went wrong. Please try again.'),
                    ),
            },
        );

    return (
        <>
            <Head title={__('Users')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={__('Users')}
                        description={__(
                            'People who can sign in to this workspace, their roles and branches.',
                        )}
                    />
                    <Button onClick={() => setInviting(true)}>
                        <UserPlus className="size-4" aria-hidden />
                        {__('Invite user')}
                    </Button>
                </div>

                <section aria-labelledby="members-heading" className="space-y-3">
                    <h2 id="members-heading" className="text-sm font-medium text-muted-foreground">
                        {__('Members')} ({members.length})
                    </h2>
                    {members.length === 0 ? (
                        <div
                            className="flex flex-col items-center gap-2 rounded-2xl border border-dashed p-8 text-center"
                            role="status"
                        >
                            <UsersIcon className="size-8 text-muted-foreground" aria-hidden />
                            <p className="text-sm text-muted-foreground">{__('No members yet.')}</p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto rounded-2xl border border-border/70 bg-card dark:border-transparent">
                            <table className="w-full min-w-[640px] text-sm">
                                <thead className="bg-muted/50 text-start text-xs text-muted-foreground">
                                    <tr>
                                        <th scope="col" className="p-3 text-start font-medium">
                                            {__('Name')}
                                        </th>
                                        <th scope="col" className="p-3 text-start font-medium">
                                            {__('Roles')}
                                        </th>
                                        <th scope="col" className="p-3 text-start font-medium">
                                            {__('Branches')}
                                        </th>
                                        <th scope="col" className="p-3 text-start font-medium">
                                            {__('Last active')}
                                        </th>
                                        <th scope="col" className="p-3">
                                            <span className="sr-only">{__('Actions')}</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {members.map((m) => (
                                        <tr key={m.id} className="border-t">
                                            <td className="p-3">
                                                <div className="flex items-center gap-2">
                                                    <span
                                                        className="truncate font-medium"
                                                        title={m.name}
                                                    >
                                                        {m.name}
                                                    </span>
                                                    {m.is_owner && <Badge>{__('Owner')}</Badge>}
                                                    {m.status === 'disabled' && (
                                                        <Badge variant="outline">
                                                            {__('Disabled')}
                                                        </Badge>
                                                    )}
                                                    {m.two_factor && (
                                                        <ShieldCheck
                                                            className="size-4 text-emerald-600"
                                                            aria-label={__('Two-factor enabled')}
                                                        />
                                                    )}
                                                </div>
                                                <div className="truncate text-xs text-muted-foreground">
                                                    {m.email}
                                                    {m.title ? ` · ${m.title}` : ''}
                                                </div>
                                            </td>
                                            <td className="p-3">
                                                <div className="flex flex-wrap gap-1">
                                                    {m.roles.length === 0 ? (
                                                        <span className="text-muted-foreground">
                                                            —
                                                        </span>
                                                    ) : (
                                                        m.roles.map((r) => (
                                                            <Badge key={r} variant="secondary">
                                                                {r}
                                                            </Badge>
                                                        ))
                                                    )}
                                                </div>
                                            </td>
                                            <td className="p-3 text-muted-foreground">
                                                {m.branch_ids === null
                                                    ? __('All branches')
                                                    : m.branch_ids.map(branchName).join(', ')}
                                            </td>
                                            <td className="p-3 text-muted-foreground">
                                                {m.last_active_at ? (
                                                    <time
                                                        dateTime={m.last_active_at}
                                                        title={m.last_active_at}
                                                    >
                                                        {formatLastActive(m.last_active_at, locale)}
                                                    </time>
                                                ) : (
                                                    __('Never')
                                                )}
                                            </td>
                                            <td className="p-3 text-end">
                                                {!m.is_owner && (
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger asChild>
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label={__(
                                                                    'Actions for :name',
                                                                    { name: m.name },
                                                                )}
                                                            >
                                                                <MoreHorizontal className="size-4" />
                                                            </Button>
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent align="end">
                                                            <DropdownMenuItem
                                                                onSelect={() => setEditing(m)}
                                                            >
                                                                {__('Edit access')}
                                                            </DropdownMenuItem>
                                                            {!m.is_me &&
                                                                (m.status === 'disabled' ? (
                                                                    <DropdownMenuItem
                                                                        onSelect={() =>
                                                                            post(
                                                                                enable.url({
                                                                                    membership:
                                                                                        m.id,
                                                                                }),
                                                                            )
                                                                        }
                                                                    >
                                                                        {__('Enable')}
                                                                    </DropdownMenuItem>
                                                                ) : (
                                                                    <DropdownMenuItem
                                                                        variant="destructive"
                                                                        onSelect={() =>
                                                                            post(
                                                                                disable.url({
                                                                                    membership:
                                                                                        m.id,
                                                                                }),
                                                                            )
                                                                        }
                                                                    >
                                                                        {__('Disable')}
                                                                    </DropdownMenuItem>
                                                                ))}
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section aria-labelledby="invitations-heading" className="space-y-3">
                    <h2
                        id="invitations-heading"
                        className="text-sm font-medium text-muted-foreground"
                    >
                        {__('Pending invitations')} ({invitations.length})
                    </h2>
                    {invitations.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {__('No pending invitations.')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-2xl border">
                            {invitations.map((inv) => (
                                <li
                                    key={inv.id}
                                    className="flex flex-wrap items-center gap-3 p-3 text-sm"
                                >
                                    <Mail className="size-4 text-muted-foreground" aria-hidden />
                                    <span className="min-w-0 flex-1 truncate">{inv.email}</span>
                                    <span className="flex flex-wrap gap-1">
                                        {inv.roles.map((r) => (
                                            <Badge key={r} variant="secondary">
                                                {r}
                                            </Badge>
                                        ))}
                                    </span>
                                    <Badge
                                        variant={
                                            inv.state === 'expired' ? 'destructive' : 'outline'
                                        }
                                    >
                                        {inv.state === 'expired'
                                            ? __('Expired')
                                            : __('Expires :when', {
                                                  when: formatLastActive(inv.expires_at, locale),
                                              })}
                                    </Badge>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => post(resend.url({ invitation: inv.id }))}
                                    >
                                        <RotateCw className="size-4" aria-hidden />
                                        {__('Resend')}
                                    </Button>
                                    <ConfirmDialog
                                        trigger={
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive hover:text-destructive"
                                            >
                                                <X className="size-4" aria-hidden />
                                                {__('Revoke')}
                                            </Button>
                                        }
                                        title={__('Revoke the invitation for :email?', {
                                            email: inv.email,
                                        })}
                                        description={__(
                                            'The link in their email will stop working.',
                                        )}
                                        confirmLabel={__('Revoke')}
                                        onConfirm={(close) =>
                                            router.delete(
                                                revokeInvitation.url({ invitation: inv.id }),
                                                { preserveScroll: true, onSuccess: close },
                                            )
                                        }
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <Sheet open={inviting} onOpenChange={setInviting}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    {inviting && (
                        <InviteForm
                            roles={roles}
                            branches={branches}
                            onDone={() => setInviting(false)}
                        />
                    )}
                </SheetContent>
            </Sheet>
            <Sheet open={editing !== null} onOpenChange={(open) => !open && setEditing(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    {editing && (
                        <EditMemberForm
                            key={editing.id}
                            member={editing}
                            roles={roles}
                            branches={branches}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function InviteForm({
    roles,
    branches,
    onDone,
}: {
    roles: string[];
    branches: BranchOption[];
    onDone: () => void;
}) {
    const __ = useTrans();
    const form = useForm({
        email: '',
        title: '',
        roles: [] as string[],
        all_branches: true,
        branch_ids: [] as string[],
    });

    return (
        <form
            className="flex h-full flex-col"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(storeInvitation.url(), { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <SheetHeader>
                <SheetTitle>{__('Invite user')}</SheetTitle>
                <SheetDescription>
                    {__('They will get an email with a link to join this workspace.')}
                </SheetDescription>
            </SheetHeader>
            <div className="grid gap-4 px-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="invite-email">{__('Email')}</Label>
                    <Input
                        id="invite-email"
                        type="email"
                        required
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                    <InputError message={form.errors.email} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="invite-title">{__('Job title (optional)')}</Label>
                    <Input
                        id="invite-title"
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                        maxLength={100}
                    />
                </div>
                <AccessFields
                    roles={roles}
                    branches={branches}
                    selectedRoles={form.data.roles}
                    allBranches={form.data.all_branches}
                    branchIds={form.data.branch_ids}
                    onRoles={(v) => form.setData('roles', v)}
                    onAllBranches={(v) => form.setData('all_branches', v)}
                    onBranchIds={(v) => form.setData('branch_ids', v)}
                    errors={form.errors}
                />
            </div>
            <SheetFooter className="mt-auto flex-row justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {__('Cancel')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? __('Sending…') : __('Send invitation')}
                </Button>
            </SheetFooter>
        </form>
    );
}

function EditMemberForm({
    member,
    roles,
    branches,
    onDone,
}: {
    member: Member;
    roles: string[];
    branches: BranchOption[];
    onDone: () => void;
}) {
    const __ = useTrans();
    const form = useForm({
        title: member.title ?? '',
        roles: member.roles,
        all_branches: member.branch_ids === null,
        branch_ids: member.branch_ids ?? [],
    });

    return (
        <form
            className="flex h-full flex-col"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(update.url({ membership: member.id }), {
                    preserveScroll: true,
                    onSuccess: onDone,
                });
            }}
        >
            <SheetHeader>
                <SheetTitle>{__('Edit access for :name', { name: member.name })}</SheetTitle>
                <SheetDescription>{member.email}</SheetDescription>
            </SheetHeader>
            <div className="grid gap-4 px-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="member-title">{__('Job title (optional)')}</Label>
                    <Input
                        id="member-title"
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                        maxLength={100}
                    />
                </div>
                <AccessFields
                    roles={roles}
                    branches={branches}
                    selectedRoles={form.data.roles}
                    allBranches={form.data.all_branches}
                    branchIds={form.data.branch_ids}
                    onRoles={(v) => form.setData('roles', v)}
                    onAllBranches={(v) => form.setData('all_branches', v)}
                    onBranchIds={(v) => form.setData('branch_ids', v)}
                    errors={form.errors}
                />
            </div>
            <SheetFooter className="mt-auto flex-row justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {__('Cancel')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? __('Saving…') : __('Save')}
                </Button>
            </SheetFooter>
        </form>
    );
}
