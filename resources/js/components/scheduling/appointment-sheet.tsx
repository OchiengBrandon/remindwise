import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { PersonPicker, type PickedPerson } from '@/components/records/person-picker';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';
import { store, update } from '@/routes/appointments';
import { toLocalInput, type AppointmentRow, type SchedulingOptions } from './types';

const NONE = '__none';

/** Book or edit/reschedule an appointment. */
export function AppointmentSheet({
    open,
    onOpenChange,
    options,
    appointment,
    defaultStart,
    person,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    options: SchedulingOptions;
    appointment?: AppointmentRow | null;
    defaultStart?: string;
    person?: PickedPerson | null;
}) {
    const __ = useTrans();
    const term = useTerm();
    const initialPerson: PickedPerson | null = appointment
        ? {
              id: appointment.person_id,
              name: appointment.person_name ?? '',
              number: '',
              phone: appointment.person_phone,
          }
        : (person ?? null);
    const form = useForm({
        person: initialPerson,
        appointment_type_id: appointment?.type_id ?? options.types[0]?.id ?? '',
        primary_user_id: appointment?.practitioner_id ?? '',
        starts_at: appointment ? toLocalInput(appointment.starts_at) : (defaultStart ?? ''),
        duration_minutes: appointment?.duration_minutes ?? options.types[0]?.duration_minutes ?? 30,
        notes: appointment?.notes ?? '',
    });
    const e = form.errors as Record<string, string | undefined>;

    const submit = (ev: React.FormEvent) => {
        ev.preventDefault();
        form.transform((d) => ({
            person_id: d.person?.id ?? '',
            appointment_type_id: d.appointment_type_id || null,
            primary_user_id: d.primary_user_id || null,
            starts_at: d.starts_at ? new Date(d.starts_at).toISOString() : '',
            duration_minutes: d.duration_minutes,
            notes: d.notes || null,
        }));
        const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
        if (appointment) form.put(update.url({ appointment: appointment.id }), done);
        else form.post(store.url(), done);
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle>
                        {appointment
                            ? __('Edit :term', { term: term('appointment').toLowerCase() })
                            : __('Book :term', { term: term('appointment').toLowerCase() })}
                    </SheetTitle>
                </SheetHeader>
                <form className="grid gap-4 px-4 pb-6" onSubmit={submit}>
                    <div className="grid gap-1.5">
                        <Label htmlFor="a-person">{term('person')}</Label>
                        <PersonPicker
                            id="a-person"
                            value={form.data.person}
                            onChange={(p) => form.setData('person', p)}
                        />
                        <InputError message={e.person_id} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="a-type">{__('Type')}</Label>
                        <Select
                            value={form.data.appointment_type_id || NONE}
                            onValueChange={(v) => {
                                const type = options.types.find((t) => t.id === v);
                                form.setData((d) => ({
                                    ...d,
                                    appointment_type_id: v === NONE ? '' : v,
                                    duration_minutes: type?.duration_minutes ?? d.duration_minutes,
                                }));
                            }}
                        >
                            <SelectTrigger id="a-type">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {options.types.map((t) => (
                                    <SelectItem key={t.id} value={t.id}>
                                        {t.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="a-start">{__('Date and time')}</Label>
                            <Input
                                id="a-start"
                                type="datetime-local"
                                required
                                value={form.data.starts_at}
                                onChange={(x) => form.setData('starts_at', x.target.value)}
                            />
                            <InputError message={e.starts_at} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="a-duration">{__('Minutes')}</Label>
                            <Input
                                id="a-duration"
                                type="number"
                                min={5}
                                step={5}
                                value={form.data.duration_minutes}
                                onChange={(x) =>
                                    form.setData('duration_minutes', Number(x.target.value))
                                }
                            />
                        </div>
                    </div>
                    {options.practitioners.length > 0 && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="a-practitioner">{term('practitioner')}</Label>
                            <Select
                                value={form.data.primary_user_id || NONE}
                                onValueChange={(v) =>
                                    form.setData('primary_user_id', v === NONE ? '' : v)
                                }
                            >
                                <SelectTrigger id="a-practitioner">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NONE}>{__('Anyone')}</SelectItem>
                                    {options.practitioners.map((p) => (
                                        <SelectItem key={p.id} value={p.id}>
                                            {p.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                    <div className="grid gap-1.5">
                        <Label htmlFor="a-notes">{__('Notes')}</Label>
                        <Textarea
                            id="a-notes"
                            rows={3}
                            value={form.data.notes}
                            onChange={(x) => form.setData('notes', x.target.value)}
                        />
                    </div>
                    <Button type="submit" disabled={form.processing || !form.data.person}>
                        {appointment ? __('Save') : __('Book')}
                    </Button>
                </form>
            </SheetContent>
        </Sheet>
    );
}
