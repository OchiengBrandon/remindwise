import { Head, router, useForm } from '@inertiajs/react';
import { CreditCard, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { formatMinor } from '@/lib/money';
import { useTrans } from '@/lib/i18n';
import { destroy, store, update } from '@/routes/platform/plans';

type Limits = {
    users: number | null;
    branches: number | null;
    patients: number | null;
    monthly_sms_included: number | null;
    email_included: number | null;
    workflows: number | null;
    api_access: boolean;
    integrations: string[];
    /** Features the plan switches off (absent or true = allowed). */
    features?: Record<string, boolean>;
};

type FeatureOption = { key: string; label: string };

type Plan = {
    id: string;
    key: string;
    name: { en: string; sw?: string };
    description: { en?: string; sw?: string } | null;
    limits: Limits;
    price_minor: number;
    currency: string;
    billing_period: 'monthly' | 'quarterly' | 'yearly';
    is_public: boolean;
    is_active: boolean;
    sort_order: number;
    tenants_count: number;
};

const numericLimits = [
    'users',
    'branches',
    'patients',
    'monthly_sms_included',
    'email_included',
    'workflows',
] as const;

export default function Plans({
    plans,
    default_currency,
    feature_catalog,
}: {
    plans: Plan[];
    default_currency: string;
    feature_catalog: FeatureOption[];
}) {
    const __ = useTrans();
    const [editing, setEditing] = useState<Plan | 'new' | null>(null);

    return (
        <>
            <Head title={__('Plans')} />
            <div className="flex flex-col gap-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={__('Plans')}
                        description={__(
                            'Subscription plans with their limits and monthly allowances.',
                        )}
                    />
                    <Button onClick={() => setEditing('new')}>
                        <Plus className="size-4" aria-hidden />
                        {__('New plan')}
                    </Button>
                </div>
                {plans.length === 0 ? (
                    <div
                        className="flex flex-col items-center gap-3 rounded-2xl border border-dashed bg-background p-10 text-center"
                        role="status"
                    >
                        <CreditCard className="size-10 text-muted-foreground" aria-hidden />
                        <p className="text-sm text-muted-foreground">{__('No plans yet.')}</p>
                        <Button onClick={() => setEditing('new')}>{__('New plan')}</Button>
                    </div>
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {plans.map((plan) => (
                            <li
                                key={plan.id}
                                className="flex flex-col gap-3 rounded-3xl border border-border/70 bg-card p-4 dark:border-transparent"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h3 className="font-medium">{plan.name.en}</h3>
                                        <p className="text-xs text-muted-foreground">{plan.key}</p>
                                    </div>
                                    <div className="flex gap-1">
                                        {!plan.is_active && (
                                            <Badge variant="outline">{__('Inactive')}</Badge>
                                        )}
                                        {!plan.is_public && (
                                            <Badge variant="secondary">{__('Private')}</Badge>
                                        )}
                                    </div>
                                </div>
                                <p className="text-2xl font-semibold tabular-nums">
                                    {formatMinor(plan.price_minor, plan.currency)}
                                    <span className="text-sm font-normal text-muted-foreground">
                                        {' '}
                                        / {__(`period.${plan.billing_period}`)}
                                    </span>
                                </p>
                                <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                    {numericLimits.map((key) => (
                                        <div key={key} className="contents">
                                            <dt className="text-muted-foreground">
                                                {__(`limit.${key}`)}
                                            </dt>
                                            <dd className="text-end tabular-nums">
                                                {plan.limits[key] ?? __('Unlimited')}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                                <p className="text-xs text-muted-foreground">
                                    {__(':count workspaces', { count: plan.tenants_count })}
                                </p>
                                <div className="mt-auto flex gap-1">
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => setEditing(plan)}
                                    >
                                        <Pencil className="size-4" aria-hidden />
                                        {__('Edit')}
                                    </Button>
                                    <ConfirmDialog
                                        trigger={
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive hover:text-destructive"
                                                disabled={plan.tenants_count > 0}
                                            >
                                                <Trash2 className="size-4" aria-hidden />
                                                {__('Delete')}
                                            </Button>
                                        }
                                        title={__('Delete plan “:name”?', { name: plan.name.en })}
                                        confirmLabel={__('Delete')}
                                        onConfirm={(close) =>
                                            router.delete(destroy.url({ plan: plan.id }), {
                                                onSuccess: close,
                                                onError: (e) =>
                                                    toast.error(
                                                        e.plan ?? __('Could not delete the plan.'),
                                                    ),
                                            })
                                        }
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <Sheet open={editing !== null} onOpenChange={(open) => !open && setEditing(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    {editing !== null && (
                        <PlanForm
                            key={editing === 'new' ? 'new' : editing.id}
                            plan={editing === 'new' ? null : editing}
                            currency={default_currency}
                            featureCatalog={feature_catalog}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function PlanForm({
    plan,
    currency,
    featureCatalog,
    onDone,
}: {
    plan: Plan | null;
    currency: string;
    featureCatalog: FeatureOption[];
    onDone: () => void;
}) {
    const __ = useTrans();
    const form = useForm({
        key: plan?.key ?? '',
        name: { en: plan?.name.en ?? '', sw: plan?.name.sw ?? '' },
        description: { en: plan?.description?.en ?? '', sw: plan?.description?.sw ?? '' },
        limits: plan
            ? { ...plan.limits, features: plan.limits.features ?? {} }
            : {
                  users: null,
                  branches: null,
                  patients: null,
                  monthly_sms_included: 0,
                  email_included: 0,
                  workflows: null,
                  api_access: false,
                  integrations: [] as string[],
                  features: {} as Record<string, boolean>,
              },
        price_minor: plan?.price_minor ?? 0,
        currency: plan?.currency ?? currency,
        billing_period: plan?.billing_period ?? 'monthly',
        is_public: plan?.is_public ?? true,
        is_active: plan?.is_active ?? true,
        sort_order: plan?.sort_order ?? 0,
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form
            className="flex h-full flex-col"
            onSubmit={(e) => {
                e.preventDefault();
                if (plan) form.put(update.url({ plan: plan.id }), { onSuccess: onDone });
                else form.post(store.url(), { onSuccess: onDone });
            }}
        >
            <SheetHeader>
                <SheetTitle>{plan ? __('Edit plan') : __('New plan')}</SheetTitle>
                <SheetDescription>{__('Leave a limit empty for unlimited.')}</SheetDescription>
            </SheetHeader>
            <div className="grid gap-4 px-4">
                <div className="grid grid-cols-2 gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="p-key">{__('Key')}</Label>
                        <Input
                            id="p-key"
                            value={form.data.key}
                            onChange={(e) => form.setData('key', e.target.value)}
                            required
                        />
                        <InputError message={errors.key} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="p-sort">{__('Sort order')}</Label>
                        <Input
                            id="p-sort"
                            type="number"
                            min={0}
                            value={form.data.sort_order}
                            onChange={(e) => form.setData('sort_order', Number(e.target.value))}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="p-name-en">{__('Name (English)')}</Label>
                        <Input
                            id="p-name-en"
                            value={form.data.name.en}
                            onChange={(e) =>
                                form.setData('name', { ...form.data.name, en: e.target.value })
                            }
                            required
                        />
                        <InputError message={errors['name.en']} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="p-name-sw">{__('Name (Swahili)')}</Label>
                        <Input
                            id="p-name-sw"
                            value={form.data.name.sw}
                            onChange={(e) =>
                                form.setData('name', { ...form.data.name, sw: e.target.value })
                            }
                        />
                    </div>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="p-desc">{__('Description (English)')}</Label>
                    <Input
                        id="p-desc"
                        value={form.data.description.en}
                        onChange={(e) =>
                            form.setData('description', {
                                ...form.data.description,
                                en: e.target.value,
                            })
                        }
                    />
                </div>
                <div className="grid grid-cols-3 gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="p-price">{__('Price (minor units)')}</Label>
                        <Input
                            id="p-price"
                            type="number"
                            min={0}
                            value={form.data.price_minor}
                            onChange={(e) => form.setData('price_minor', Number(e.target.value))}
                        />
                        <InputError message={errors.price_minor} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="p-currency">{__('Currency')}</Label>
                        <Input
                            id="p-currency"
                            maxLength={3}
                            value={form.data.currency}
                            onChange={(e) => form.setData('currency', e.target.value.toUpperCase())}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="p-period">{__('Billing period')}</Label>
                        <select
                            id="p-period"
                            className="h-9 rounded-full border bg-background px-3 text-sm"
                            value={form.data.billing_period}
                            onChange={(e) =>
                                form.setData(
                                    'billing_period',
                                    e.target.value as Plan['billing_period'],
                                )
                            }
                        >
                            {(['monthly', 'quarterly', 'yearly'] as const).map((p) => (
                                <option key={p} value={p}>
                                    {__(`period.${p}`)}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>
                <fieldset className="grid grid-cols-2 gap-3">
                    <legend className="mb-1 text-sm font-medium">{__('Limits')}</legend>
                    {numericLimits.map((key) => (
                        <div key={key} className="grid gap-1.5">
                            <Label htmlFor={`p-${key}`}>{__(`limit.${key}`)}</Label>
                            <Input
                                id={`p-${key}`}
                                type="number"
                                min={0}
                                value={form.data.limits[key] ?? ''}
                                placeholder={__('Unlimited')}
                                onChange={(e) =>
                                    form.setData('limits', {
                                        ...form.data.limits,
                                        [key]:
                                            e.target.value === '' ? null : Number(e.target.value),
                                    })
                                }
                            />
                            <InputError message={errors[`limits.${key}`]} />
                        </div>
                    ))}
                </fieldset>
                <div className="grid gap-1.5">
                    <Label htmlFor="p-integrations">
                        {__('Included integrations (comma separated keys)')}
                    </Label>
                    <Input
                        id="p-integrations"
                        value={form.data.limits.integrations.join(', ')}
                        onChange={(e) =>
                            form.setData('limits', {
                                ...form.data.limits,
                                integrations: e.target.value
                                    .split(',')
                                    .map((v) => v.trim())
                                    .filter(Boolean),
                            })
                        }
                    />
                </div>
                {(['api_access', 'is_public', 'is_active'] as const).map((flag) => (
                    <label key={flag} className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={
                                flag === 'api_access'
                                    ? form.data.limits.api_access
                                    : form.data[flag]
                            }
                            onCheckedChange={(v) =>
                                flag === 'api_access'
                                    ? form.setData('limits', {
                                          ...form.data.limits,
                                          api_access: v === true,
                                      })
                                    : form.setData(flag, v === true)
                            }
                        />
                        {__(`flag.${flag}`)}
                    </label>
                ))}
                {featureCatalog.length > 0 && (
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">
                            {__('Features included')}
                        </legend>
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            {featureCatalog.map((feature) => (
                                <label
                                    key={feature.key}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        checked={form.data.limits.features?.[feature.key] !== false}
                                        onCheckedChange={(v) =>
                                            form.setData('limits', {
                                                ...form.data.limits,
                                                features: {
                                                    ...form.data.limits.features,
                                                    [feature.key]: v === true,
                                                },
                                            })
                                        }
                                    />
                                    {feature.label}
                                </label>
                            ))}
                        </div>
                        <InputError message={errors['limits.features']} />
                    </fieldset>
                )}
            </div>
            <SheetFooter className="mt-auto flex-row justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {__('Cancel')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? __('Saving…') : __('Save plan')}
                </Button>
            </SheetFooter>
        </form>
    );
}
