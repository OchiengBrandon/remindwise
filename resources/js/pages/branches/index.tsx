import { Head, router, useForm } from '@inertiajs/react';
import { Building2, MapPin, Pencil, Plus, Star, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { LocationPicker } from '@/components/map/location-picker';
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
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { destroy, store, update } from '@/routes/branches';

type Branch = {
    id: string;
    code: string;
    name: string;
    phone: string | null;
    email: string | null;
    address_line: string | null;
    town: string | null;
    county: string | null;
    latitude: number | null;
    longitude: number | null;
    map_url: string | null;
    map_link: string | null;
    timezone: string | null;
    is_default: boolean;
    is_active: boolean;
};

type FormData = Omit<Branch, 'id' | 'map_link'>;

const empty: FormData = {
    code: '',
    name: '',
    phone: '',
    email: '',
    address_line: '',
    town: '',
    county: '',
    latitude: null,
    longitude: null,
    map_url: '',
    timezone: null,
    is_default: false,
    is_active: true,
};

export default function Branches({
    branches,
    timezones,
}: {
    branches: Branch[];
    timezones: string[];
}) {
    const __ = useTrans();
    const can = useCan();
    const [editing, setEditing] = useState<Branch | 'new' | null>(null);

    const remove = (branch: Branch, close: () => void) => {
        router.delete(destroy.url({ branch: branch.id }), {
            preserveScroll: true,
            onSuccess: close,
            onError: (errors) => toast.error(errors.branch ?? __('Could not delete the branch.')),
        });
    };

    return (
        <>
            <Head title={__('Branches')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={__('Branches')}
                        description={__(
                            'Locations where you serve customers. One branch is the default.',
                        )}
                    />
                    {can('settings.manage') && (
                        <Button onClick={() => setEditing('new')}>
                            <Plus className="size-4" aria-hidden />
                            {__('New branch')}
                        </Button>
                    )}
                </div>

                {branches.length === 0 ? (
                    <div
                        className="flex flex-col items-center gap-3 rounded-2xl border border-dashed p-10 text-center"
                        role="status"
                    >
                        <Building2 className="size-10 text-muted-foreground" aria-hidden />
                        <h2 className="font-medium">{__('No branches yet')}</h2>
                        <p className="max-w-sm text-sm text-muted-foreground">
                            {__('Add your first location to start booking and messaging.')}
                        </p>
                        <Button onClick={() => setEditing('new')}>{__('New branch')}</Button>
                    </div>
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {branches.map((branch) => (
                            <li
                                key={branch.id}
                                className="flex flex-col gap-2 rounded-2xl border p-4"
                            >
                                <div className="flex items-start gap-2">
                                    <div className="min-w-0 flex-1">
                                        <h3 className="truncate font-medium" title={branch.name}>
                                            {branch.name}
                                        </h3>
                                        <p className="text-xs text-muted-foreground">
                                            {branch.code}
                                        </p>
                                    </div>
                                    {branch.is_default && (
                                        <Badge>
                                            <Star className="size-3" aria-hidden />
                                            {__('Default')}
                                        </Badge>
                                    )}
                                    {!branch.is_active && (
                                        <Badge variant="outline">{__('Inactive')}</Badge>
                                    )}
                                </div>
                                <p className="line-clamp-2 text-sm text-muted-foreground">
                                    {[branch.address_line, branch.town, branch.county]
                                        .filter(Boolean)
                                        .join(', ') || __('No address yet')}
                                </p>
                                <div className="mt-auto flex flex-wrap gap-1">
                                    {branch.map_link && (
                                        <Button variant="ghost" size="sm" asChild>
                                            <a
                                                href={branch.map_link}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <MapPin className="size-4" aria-hidden />
                                                {__('Map')}
                                            </a>
                                        </Button>
                                    )}
                                    {can('settings.manage') && (
                                        <>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setEditing(branch)}
                                            >
                                                <Pencil className="size-4" aria-hidden />
                                                {__('Edit')}
                                            </Button>
                                            {!branch.is_default && (
                                                <ConfirmDialog
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            className="text-destructive hover:text-destructive"
                                                        >
                                                            <Trash2
                                                                className="size-4"
                                                                aria-hidden
                                                            />
                                                            {__('Delete')}
                                                        </Button>
                                                    }
                                                    title={__('Delete branch “:name”?', {
                                                        name: branch.name,
                                                    })}
                                                    description={__(
                                                        'Existing records keep their history. This cannot be undone from the app.',
                                                    )}
                                                    confirmLabel={__('Delete')}
                                                    onConfirm={(close) => remove(branch, close)}
                                                />
                                            )}
                                        </>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <Sheet open={editing !== null} onOpenChange={(open) => !open && setEditing(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
                    {editing !== null && (
                        <BranchForm
                            key={editing === 'new' ? 'new' : editing.id}
                            branch={editing === 'new' ? null : editing}
                            timezones={timezones}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function BranchForm({
    branch,
    timezones,
    onDone,
}: {
    branch: Branch | null;
    timezones: string[];
    onDone: () => void;
}) {
    const __ = useTrans();
    const form = useForm<FormData>(branch ? { ...branch } : { ...empty });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (branch) form.put(update.url({ branch: branch.id }), options);
        else form.post(store.url(), options);
    };

    const text = (
        field: keyof FormData,
        label: string,
        props: React.ComponentProps<typeof Input> = {},
    ) => (
        <div className="grid gap-1.5">
            <Label htmlFor={field}>{label}</Label>
            <Input
                id={field}
                value={(form.data[field] as string | null) ?? ''}
                onChange={(e) => form.setData(field, e.target.value as never)}
                aria-invalid={form.errors[field] !== undefined}
                {...props}
            />
            <InputError message={form.errors[field]} />
        </div>
    );

    return (
        <form onSubmit={submit} className="flex h-full flex-col">
            <SheetHeader>
                <SheetTitle>{branch ? __('Edit branch') : __('New branch')}</SheetTitle>
                <SheetDescription>
                    {__('Contact details appear in messages and on the booking page.')}
                </SheetDescription>
            </SheetHeader>
            <div className="grid gap-4 px-4">
                <div className="grid grid-cols-3 gap-3">
                    {text('code', __('Code'), {
                        required: true,
                        maxLength: 30,
                        className: 'uppercase',
                    })}
                    <div className="col-span-2">
                        {text('name', __('Name'), { required: true, maxLength: 255 })}
                    </div>
                </div>
                <div className="grid grid-cols-2 gap-3">
                    {text('phone', __('Phone'), { type: 'tel', autoComplete: 'tel' })}
                    {text('email', __('Email'), { type: 'email' })}
                </div>
                {text('address_line', __('Address'))}
                <div className="grid grid-cols-2 gap-3">
                    {text('town', __('Town'))}
                    {text('county', __('County'))}
                </div>
                <LocationPicker
                    latitude={form.data.latitude}
                    longitude={form.data.longitude}
                    onChange={(lat, lng) =>
                        form.setData((data) => ({ ...data, latitude: lat, longitude: lng }))
                    }
                    errors={{ latitude: form.errors.latitude, longitude: form.errors.longitude }}
                />
                {text('map_url', __('Map link (optional)'), {
                    type: 'url',
                    placeholder: 'https://',
                })}
                <div className="grid gap-1.5">
                    <Label htmlFor="timezone">{__('Time zone')}</Label>
                    <select
                        id="timezone"
                        className="h-9 rounded-full border bg-background px-3 text-sm"
                        value={form.data.timezone ?? ''}
                        onChange={(e) =>
                            form.setData('timezone', e.target.value === '' ? null : e.target.value)
                        }
                    >
                        <option value="">{__('Same as the workspace')}</option>
                        {timezones.map((tz) => (
                            <option key={tz} value={tz}>
                                {tz}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.timezone} />
                </div>
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.is_default}
                        onCheckedChange={(v) => form.setData('is_default', v === true)}
                    />
                    {__('Default branch')}
                </label>
                <InputError message={form.errors.is_default} />
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.is_active}
                        onCheckedChange={(v) => form.setData('is_active', v === true)}
                    />
                    {__('Active')}
                </label>
                <InputError message={form.errors.is_active} />
            </div>
            <SheetFooter className="mt-auto flex-row justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {__('Cancel')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? __('Saving…') : __('Save branch')}
                </Button>
            </SheetFooter>
        </form>
    );
}
