import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Building, ChevronLeft, ChevronRight, Plus, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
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
    impersonate,
    index,
    members as membersRoute,
    plan as changePlan,
    status as changeStatus,
    store,
} from '@/routes/platform/tenants';

const members_url = (tenant: string) => membersRoute.url({ tenant });

type TenantRow = {
    id: string;
    name: string;
    slug: string;
    status: 'onboarding' | 'active' | 'suspended' | 'closed';
    business_type_key: string;
    plan: string | null;
    plan_id: string | null;
    members_count: number;
    branches_count: number;
    trial_ends_at: string | null;
    suspension_reason: string | null;
    created_at: string | null;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    tenants: Paginated<TenantRow>;
    filters: { search: string; status: string };
    plans: { id: string; name: string }[];
    statuses: string[];
    timezones: string[];
    defaults: { business_type_key: string; timezone: string };
};

const statusVariant: Record<
    TenantRow['status'],
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    active: 'default',
    onboarding: 'secondary',
    suspended: 'destructive',
    closed: 'outline',
};

export default function PlatformTenants({
    tenants,
    filters,
    plans,
    statuses,
    timezones,
    defaults,
}: Props) {
    const __ = useTrans();
    const { operator } = usePage().props;
    const abilities = new Set(operator?.abilities ?? []);
    const [search, setSearch] = useState(filters.search);
    const [creating, setCreating] = useState(false);
    const [suspending, setSuspending] = useState<TenantRow | null>(null);
    const [impersonating, setImpersonating] = useState<TenantRow | null>(null);
    const [reason, setReason] = useState('');

    useEffect(() => {
        if (search === filters.search) return;
        const timer = window.setTimeout(() => {
            router.get(
                index.url(),
                { search, status: filters.status },
                { preserveState: true, replace: true, only: ['tenants', 'filters'] },
            );
        }, 250);
        return () => window.clearTimeout(timer);
    }, [search, filters.search, filters.status]);

    const setStatus = (tenant: TenantRow, status: string, withReason: string | null = null) => {
        if (status === 'suspended' && withReason === null) {
            setReason('');
            setSuspending(tenant);
            return;
        }
        router.put(
            changeStatus.url({ tenant: tenant.id }),
            { status, reason: withReason },
            {
                preserveScroll: true,
                onSuccess: () => setSuspending(null),
                onError: (errors) =>
                    toast.error(
                        Object.values(errors)[0] ?? __('Something went wrong. Please try again.'),
                    ),
            },
        );
    };

    return (
        <>
            <Head title={__('Workspaces')} />
            <div className="flex flex-col gap-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={__('Workspaces')}
                        description={__(':count businesses on the platform.', {
                            count: tenants.total,
                        })}
                    />
                    {abilities.has('platform.tenants.manage') && (
                        <Button onClick={() => setCreating(true)}>
                            <Plus className="size-4" aria-hidden />
                            {__('New workspace')}
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap gap-2">
                    <div className="relative min-w-60 flex-1 sm:max-w-sm">
                        <Search
                            className="pointer-events-none absolute start-2.5 top-2.5 size-4 text-muted-foreground"
                            aria-hidden
                        />
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder={__('Search by name or slug')}
                            aria-label={__('Search by name or slug')}
                            className="ps-8"
                        />
                    </div>
                    <select
                        aria-label={__('Status')}
                        className="h-9 rounded-full border bg-background px-3 text-sm"
                        value={filters.status}
                        onChange={(e) =>
                            router.get(
                                index.url(),
                                { search, status: e.target.value },
                                { preserveState: true, replace: true },
                            )
                        }
                    >
                        <option value="">{__('All statuses')}</option>
                        {statuses.map((s) => (
                            <option key={s} value={s}>
                                {__(`status.${s}`)}
                            </option>
                        ))}
                    </select>
                </div>

                {tenants.data.length === 0 ? (
                    <div
                        className="flex flex-col items-center gap-3 rounded-2xl border border-dashed bg-background p-10 text-center"
                        role="status"
                    >
                        <Building className="size-10 text-muted-foreground" aria-hidden />
                        <p className="text-sm text-muted-foreground">
                            {filters.search || filters.status
                                ? __('No workspaces match these filters.')
                                : __('No workspaces yet.')}
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-2xl border border-border/70 bg-card dark:border-transparent">
                        <table className="w-full min-w-[720px] text-sm">
                            <thead className="bg-muted/50 text-xs text-muted-foreground">
                                <tr>
                                    <th scope="col" className="p-3 text-start font-medium">
                                        {__('Workspace')}
                                    </th>
                                    <th scope="col" className="p-3 text-start font-medium">
                                        {__('Status')}
                                    </th>
                                    <th scope="col" className="p-3 text-start font-medium">
                                        {__('Plan')}
                                    </th>
                                    <th scope="col" className="p-3 text-end font-medium">
                                        {__('Users')}
                                    </th>
                                    <th scope="col" className="p-3 text-end font-medium">
                                        {__('Branches')}
                                    </th>
                                    <th scope="col" className="p-3">
                                        <span className="sr-only">{__('Actions')}</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {tenants.data.map((t) => (
                                    <tr key={t.id} className="border-t">
                                        <td className="p-3">
                                            <div className="font-medium">{t.name}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {t.slug} · {t.business_type_key}
                                            </div>
                                        </td>
                                        <td className="p-3">
                                            <Badge variant={statusVariant[t.status]}>
                                                {__(`status.${t.status}`)}
                                            </Badge>
                                            {t.suspension_reason && (
                                                <div className="mt-1 text-xs text-muted-foreground">
                                                    {t.suspension_reason}
                                                </div>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {t.plan ?? (
                                                <span className="text-muted-foreground">—</span>
                                            )}
                                        </td>
                                        <td className="p-3 text-end tabular-nums">
                                            {t.members_count}
                                        </td>
                                        <td className="p-3 text-end tabular-nums">
                                            {t.branches_count}
                                        </td>
                                        <td className="p-3 text-end">
                                            {(abilities.has('platform.tenants.manage') ||
                                                abilities.has('platform.tenants.plan') ||
                                                abilities.has('platform.impersonate')) && (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="outline" size="sm">
                                                            {__('Manage')}
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent
                                                        align="end"
                                                        className="min-w-48"
                                                    >
                                                        {abilities.has('platform.impersonate') &&
                                                            (t.status === 'active' ||
                                                                t.status === 'onboarding') && (
                                                                <>
                                                                    <DropdownMenuItem
                                                                        onSelect={() =>
                                                                            setImpersonating(t)
                                                                        }
                                                                    >
                                                                        {__('Sign in as a user…')}
                                                                    </DropdownMenuItem>
                                                                    <DropdownMenuSeparator />
                                                                </>
                                                            )}
                                                        {abilities.has(
                                                            'platform.tenants.manage',
                                                        ) && (
                                                            <>
                                                                <DropdownMenuLabel>
                                                                    {__('Status')}
                                                                </DropdownMenuLabel>
                                                                {statuses
                                                                    .filter(
                                                                        (s) =>
                                                                            s !== t.status &&
                                                                            s !== 'onboarding',
                                                                    )
                                                                    .map((s) => (
                                                                        <DropdownMenuItem
                                                                            key={s}
                                                                            onSelect={() =>
                                                                                setStatus(t, s)
                                                                            }
                                                                            variant={
                                                                                s === 'active'
                                                                                    ? 'default'
                                                                                    : 'destructive'
                                                                            }
                                                                        >
                                                                            {__(`action.${s}`)}
                                                                        </DropdownMenuItem>
                                                                    ))}
                                                            </>
                                                        )}
                                                        {abilities.has('platform.tenants.plan') &&
                                                            plans.length > 0 && (
                                                                <>
                                                                    <DropdownMenuSeparator />
                                                                    <DropdownMenuLabel>
                                                                        {__('Plan')}
                                                                    </DropdownMenuLabel>
                                                                    {plans.map((p) => (
                                                                        <DropdownMenuItem
                                                                            key={p.id}
                                                                            disabled={
                                                                                p.id === t.plan_id
                                                                            }
                                                                            onSelect={() =>
                                                                                router.put(
                                                                                    changePlan.url({
                                                                                        tenant: t.id,
                                                                                    }),
                                                                                    {
                                                                                        plan_id:
                                                                                            p.id,
                                                                                    },
                                                                                    {
                                                                                        preserveScroll: true,
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            {p.name}
                                                                        </DropdownMenuItem>
                                                                    ))}
                                                                </>
                                                            )}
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

                {tenants.last_page > 1 && (
                    <nav
                        className="flex items-center justify-end gap-2 text-sm"
                        aria-label={__('Pagination')}
                    >
                        <span className="text-muted-foreground">
                            {__('Page :current of :last', {
                                current: tenants.current_page,
                                last: tenants.last_page,
                            })}
                        </span>
                        <Button
                            variant="outline"
                            size="icon"
                            disabled={!tenants.prev_page_url}
                            asChild={!!tenants.prev_page_url}
                            aria-label={__('Previous page')}
                        >
                            {tenants.prev_page_url ? (
                                <Link href={tenants.prev_page_url} preserveState>
                                    <ChevronLeft className="size-4" />
                                </Link>
                            ) : (
                                <ChevronLeft className="size-4" />
                            )}
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            disabled={!tenants.next_page_url}
                            asChild={!!tenants.next_page_url}
                            aria-label={__('Next page')}
                        >
                            {tenants.next_page_url ? (
                                <Link href={tenants.next_page_url} preserveState>
                                    <ChevronRight className="size-4" />
                                </Link>
                            ) : (
                                <ChevronRight className="size-4" />
                            )}
                        </Button>
                    </nav>
                )}
            </div>

            <Dialog
                open={suspending !== null}
                onOpenChange={(open) => !open && setSuspending(null)}
            >
                <DialogContent>
                    <DialogTitle>
                        {__('Suspend :name?', { name: suspending?.name ?? '' })}
                    </DialogTitle>
                    <DialogDescription>
                        {__(
                            'Users lose access and automations stop until the workspace is reactivated.',
                        )}
                    </DialogDescription>
                    <div className="grid gap-2">
                        <Label htmlFor="suspend-reason">{__('Reason')}</Label>
                        <Input
                            id="suspend-reason"
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            maxLength={255}
                            autoFocus
                        />
                    </div>
                    <DialogFooter className="gap-2">
                        <Button variant="secondary" onClick={() => setSuspending(null)}>
                            {__('Cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={reason.trim() === ''}
                            onClick={() => suspending && setStatus(suspending, 'suspended', reason)}
                        >
                            {__('Suspend')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={impersonating !== null}
                onOpenChange={(open) => !open && setImpersonating(null)}
            >
                <DialogContent>
                    {impersonating && (
                        <ImpersonateForm
                            tenant={impersonating}
                            onCancel={() => setImpersonating(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <Sheet open={creating} onOpenChange={setCreating}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    {creating && (
                        <CreateTenantForm
                            plans={plans}
                            timezones={timezones}
                            defaults={defaults}
                            onDone={() => setCreating(false)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function CreateTenantForm({
    plans,
    timezones,
    defaults,
    onDone,
}: {
    plans: Props['plans'];
    timezones: string[];
    defaults: Props['defaults'];
    onDone: () => void;
}) {
    const __ = useTrans();
    const form = useForm({
        name: '',
        slug: '',
        business_type_key: defaults.business_type_key,
        timezone: defaults.timezone,
        plan_id: '',
        trial_days: '' as string | number,
        owner_email: '',
    });

    const field = (
        name: 'name' | 'slug' | 'business_type_key' | 'owner_email' | 'trial_days',
        label: string,
        props: React.ComponentProps<typeof Input> = {},
    ) => (
        <div className="grid gap-1.5">
            <Label htmlFor={`t-${name}`}>{label}</Label>
            <Input
                id={`t-${name}`}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                aria-invalid={form.errors[name] !== undefined}
                {...props}
            />
            <InputError message={form.errors[name]} />
        </div>
    );

    return (
        <form
            className="flex h-full flex-col"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(store.url(), { onSuccess: onDone });
            }}
        >
            <SheetHeader>
                <SheetTitle>{__('New workspace')}</SheetTitle>
                <SheetDescription>
                    {__('The owner receives an invitation and completes onboarding.')}
                </SheetDescription>
            </SheetHeader>
            <div className="grid gap-4 px-4">
                {field('name', __('Business name'), { required: true })}
                {field('slug', __('Slug (optional)'), {
                    placeholder: __('generated from the name'),
                })}
                {field('business_type_key', __('Business type key'), { required: true })}
                <div className="grid gap-1.5">
                    <Label htmlFor="t-timezone">{__('Time zone')}</Label>
                    <select
                        id="t-timezone"
                        className="h-9 rounded-full border bg-background px-3 text-sm"
                        value={form.data.timezone}
                        onChange={(e) => form.setData('timezone', e.target.value)}
                    >
                        {timezones.map((tz) => (
                            <option key={tz} value={tz}>
                                {tz}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.timezone} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="t-plan">{__('Plan')}</Label>
                    <select
                        id="t-plan"
                        className="h-9 rounded-full border bg-background px-3 text-sm"
                        value={form.data.plan_id}
                        onChange={(e) => form.setData('plan_id', e.target.value)}
                    >
                        <option value="">{__('No plan yet')}</option>
                        {plans.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.plan_id} />
                </div>
                {field('trial_days', __('Trial days (optional)'), {
                    type: 'number',
                    min: 1,
                    max: 365,
                })}
                {field('owner_email', __('Owner email'), { type: 'email', required: true })}
            </div>
            <SheetFooter className="mt-auto flex-row justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {__('Cancel')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? __('Creating…') : __('Create and invite')}
                </Button>
            </SheetFooter>
        </form>
    );
}

type Member = { id: string; name: string; email: string; is_owner: boolean };

function ImpersonateForm({ tenant, onCancel }: { tenant: TenantRow; onCancel: () => void }) {
    const __ = useTrans();
    const [members, setMembers] = useState<Member[] | null>(null);
    const [loadError, setLoadError] = useState(false);
    const form = useForm({ user_id: '', reason: '', minutes: 30 });

    useEffect(() => {
        let cancelled = false;
        fetch(members_url(tenant.id), { headers: { Accept: 'application/json' } })
            .then((response) =>
                response.ok ? response.json() : Promise.reject(new Error(String(response.status))),
            )
            .then((json: { members: Member[] }) => {
                if (!cancelled) setMembers(json.members);
            })
            .catch(() => !cancelled && setLoadError(true));
        return () => {
            cancelled = true;
        };
    }, [tenant.id]);

    return (
        <form
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(impersonate.url({ tenant: tenant.id }));
            }}
        >
            <DialogTitle>{__('Sign in to :name as a user', { name: tenant.name })}</DialogTitle>
            <DialogDescription>
                {__('Every action is recorded against you. The session ends automatically.')}
            </DialogDescription>
            {loadError ? (
                <p className="text-sm text-destructive" role="alert">
                    {__('Could not load members. Please try again.')}
                </p>
            ) : members === null ? (
                <p className="text-sm text-muted-foreground" role="status">
                    {__('Loading members…')}
                </p>
            ) : members.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {__('This workspace has no active members yet.')}
                </p>
            ) : (
                <div className="grid gap-1.5">
                    <Label htmlFor="imp-user">{__('User')}</Label>
                    <select
                        id="imp-user"
                        required
                        className="h-9 rounded-full border bg-background px-3 text-sm"
                        value={form.data.user_id}
                        onChange={(e) => form.setData('user_id', e.target.value)}
                    >
                        <option value="">{__('Choose a member')}</option>
                        {members.map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.name} — {m.email}
                                {m.is_owner ? ` (${__('Owner')})` : ''}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.user_id} />
                </div>
            )}
            <div className="grid gap-1.5">
                <Label htmlFor="imp-reason">{__('Reason (shared in the audit log)')}</Label>
                <Input
                    id="imp-reason"
                    required
                    minLength={10}
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
                <InputError message={form.errors.reason} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="imp-minutes">{__('Duration (minutes)')}</Label>
                <Input
                    id="imp-minutes"
                    type="number"
                    min={5}
                    value={form.data.minutes}
                    onChange={(e) => form.setData('minutes', Number(e.target.value))}
                />
                <InputError message={form.errors.minutes} />
            </div>
            <DialogFooter className="gap-2">
                <Button type="button" variant="secondary" onClick={onCancel}>
                    {__('Cancel')}
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={form.processing || !form.data.user_id}
                >
                    {__('Start impersonation')}
                </Button>
            </DialogFooter>
        </form>
    );
}
