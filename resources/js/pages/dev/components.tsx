import { Head } from '@inertiajs/react';
import { Bell, Mail, Plus, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { ButtonGroup, SplitButton } from '@/components/foundation/button-group';
import {
    CheckboxField,
    RadioGroupField,
    SegmentedControl,
    SwitchField,
} from '@/components/foundation/choice-fields';
import { ColorPicker } from '@/components/foundation/color-picker';
import { AsyncCombobox, Combobox, SelectField } from '@/components/foundation/combobox';
import type { Option } from '@/components/foundation/combobox';
import { DatePicker, DateRangePicker } from '@/components/foundation/date-picker';
import {
    Avatar,
    AvatarGroup,
    CopyButton,
    Kbd,
    MaskedText,
    Money,
    PhoneText,
    RelativeTime,
    StatusPill,
} from '@/components/foundation/display';
import { DurationInput } from '@/components/foundation/duration-input';
import { EmailInput } from '@/components/foundation/email-input';
import { FileDropzone } from '@/components/foundation/file-dropzone';
import { IconButton } from '@/components/foundation/icon-button';
import { InputField, TextareaField } from '@/components/foundation/input-field';
import { MoneyInput } from '@/components/foundation/money-input';
import { MultiSelect, TagInput } from '@/components/foundation/multi-select';
import { NumberInput } from '@/components/foundation/number-input';
import { PhoneInput } from '@/components/foundation/phone-input';
import { ResponsiveDialog } from '@/components/foundation/responsive-dialog';
import { StatCard } from '@/components/foundation/stat-card';
import {
    Banner,
    EmptyState,
    ErrorState,
    ForbiddenState,
    Skeletons,
} from '@/components/foundation/states';
import { DateTimePicker, TimePicker, TimeRangePicker } from '@/components/foundation/time-picker';
import { notify } from '@/components/foundation/toast';
import { UrlTabs } from '@/components/foundation/url-tabs';
import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import { Button } from '@/components/ui/button';
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/ui/hover-card';
import { Progress } from '@/components/ui/progress';
import { Spinner } from '@/components/ui/spinner';
import { useAppearance } from '@/hooks/use-appearance';
import { useDebounce } from '@/hooks/use-debounce';
import { useLocalDraft } from '@/hooks/use-local-draft';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useSelection } from '@/hooks/use-selection';

const colours: Option[] = [
    { value: 'new', label: 'New', color: '#0ea5e9' },
    { value: 'ready', label: 'Ready', color: '#16a34a' },
    { value: 'late', label: 'Late', color: '#dc2626' },
];
const many: Option[] = Array.from({ length: 12 }, (_, i) => ({
    value: `opt-${i}`,
    label: `Option ${i + 1}`,
}));

const DEMO_ROWS = ['Row 1', 'Row 2', 'Row 3', 'Row 4', 'Row 5'];

function SystemHooksDemo() {
    const selection = useSelection(DEMO_ROWS);
    const draft = useLocalDraft('gallery-note', '');
    const [note, setNote] = useState(draft.draft);
    const debounced = useDebounce(note, 250);
    const wide = useMediaQuery('(min-width: 768px)');

    return (
        <div className="grid gap-4 md:grid-cols-2">
            <div className="space-y-1 text-sm">
                <p className="text-muted-foreground">
                    Shift-click selects a range — {selection.count} selected
                </p>
                {DEMO_ROWS.map((row) => (
                    <label key={row} className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            checked={selection.isSelected(row)}
                            onChange={() => undefined}
                            onClick={(e) => selection.toggle(row, { range: e.shiftKey })}
                        />
                        {row}
                    </label>
                ))}
            </div>
            <div className="space-y-2 text-sm">
                <TextareaField
                    label="Autosaved draft"
                    value={note}
                    onChange={(e) => {
                        setNote(e.target.value);
                        draft.save(e.target.value);
                    }}
                />
                <p className="text-muted-foreground">
                    Debounced: {debounced || '—'} · viewport {wide ? '≥ md' : '< md'}
                </p>
            </div>
        </div>
    );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <section
            className="space-y-4 rounded-3xl border border-border/70 bg-card p-5 dark:border-transparent"
            aria-labelledby={title}
        >
            <h2 id={title} className="text-lg font-semibold">
                {title}
            </h2>
            {children}
        </section>
    );
}

/** Component gallery (spec 23): every foundation component with its variants and states. Local/staging only. */
export default function ComponentGallery() {
    const { appearance, updateAppearance } = useAppearance();
    const [text, setText] = useState('Hello');
    const [num, setNum] = useState<number | null>(3);
    const [money, setMoney] = useState<number | null>(125050);
    const [email, setEmail] = useState('jane@gmial.com');
    const [phone, setPhone] = useState<string | null>(null);
    const [pick, setPick] = useState<string | null>('ready');
    const [multi, setMulti] = useState<string[]>(['new']);
    const [tags, setTags] = useState<string[]>(['vip']);
    const [date, setDate] = useState<string | null>(null);
    const [range, setRange] = useState<{ from: string | null; to: string | null }>({
        from: null,
        to: null,
    });
    const [time, setTime] = useState<string | null>('08:30');
    const [times, setTimes] = useState<{ start: string | null; end: string | null }>({
        start: '08:00',
        end: '17:00',
    });
    const [when, setWhen] = useState<string | null>(null);
    const [duration, setDuration] = useState<string | null>('P2DT3H');
    const [color, setColor] = useState<string | null>('#fde047');
    const [seg, setSeg] = useState('day');
    const [flag, setFlag] = useState(true);
    const [radio, setRadio] = useState<string | null>('new');
    const [dialog, setDialog] = useState(false);

    return (
        <div className="min-h-svh bg-background p-4 md:p-8">
            <Head title="Component gallery" />
            <div className="mx-auto max-w-6xl space-y-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-semibold">Component gallery</h1>
                    <SegmentedControl
                        label="Appearance"
                        value={appearance}
                        onChange={(v) => updateAppearance(v as 'light' | 'dark' | 'system')}
                        options={[
                            { value: 'light', label: 'Light' },
                            { value: 'dark', label: 'Dark' },
                            { value: 'system', label: 'System' },
                        ]}
                    />
                </header>

                <Section title="Buttons">
                    <div className="flex flex-wrap items-center gap-2">
                        {(
                            [
                                'primary',
                                'secondary',
                                'outline',
                                'ghost',
                                'destructive',
                                'link',
                            ] as const
                        ).map((v) => (
                            <Button key={v} variant={v}>
                                {v}
                            </Button>
                        ))}
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {(['xs', 'sm', 'md', 'lg'] as const).map((s) => (
                            <Button key={s} size={s} leftIcon={<Plus />}>
                                {s}
                            </Button>
                        ))}
                        <Button loading>Saving</Button>
                        <Button kbd="⌘S" leftIcon={<Save />}>
                            Save
                        </Button>
                        <Button disabled disabledReason="Connect an SMS provider first">
                            Send
                        </Button>
                        <IconButton label="Notifications">
                            <Bell />
                        </IconButton>
                        <ButtonGroup label="Views">
                            <Button variant="outline">Day</Button>
                            <Button variant="outline">Week</Button>
                        </ButtonGroup>
                        <SplitButton
                            actions={[
                                { label: 'Schedule…', onSelect: () => notify.info('Schedule') },
                                {
                                    label: 'Delete draft',
                                    destructive: true,
                                    onSelect: () => notify.error('Deleted'),
                                },
                            ]}
                        >
                            Send now
                        </SplitButton>
                    </div>
                </Section>

                <Section title="Text inputs">
                    <div className="grid gap-4 md:grid-cols-2">
                        <InputField
                            label="With counter"
                            required
                            help="Help text in a tooltip"
                            value={text}
                            maxLength={20}
                            showCount
                            clearable
                            onClear={() => setText('')}
                            onChange={(e) => setText(e.target.value)}
                        />
                        <InputField
                            label="Prefix and suffix"
                            prefix={<Mail className="size-4" />}
                            suffix=".co.ke"
                            placeholder="clinic"
                        />
                        <InputField label="Error state" error="This field is required." />
                        <TextareaField
                            label="Autosize textarea"
                            maxLength={160}
                            showCount
                            defaultValue="Grows with its content."
                        />
                        <NumberInput
                            label="Number (drag label to scrub)"
                            value={num}
                            onChange={setNum}
                            min={0}
                            max={10}
                            unit="days"
                        />
                        <MoneyInput
                            label="Money"
                            currency="KES"
                            value={money}
                            onChange={setMoney}
                        />
                        <EmailInput
                            label="Email (typo suggestion)"
                            value={email}
                            onChange={setEmail}
                        />
                        <PhoneInput
                            label="Phone"
                            value={phone}
                            onChange={(e164) => setPhone(e164)}
                        />
                    </div>
                </Section>

                <Section title="Selection">
                    <div className="grid gap-4 md:grid-cols-2">
                        <SelectField
                            label="Select (short list)"
                            options={colours}
                            value={pick}
                            onChange={(v) => setPick(v)}
                            clearable
                        />
                        <SelectField
                            label="Select (searchable, > 8)"
                            options={many}
                            value={null}
                            onChange={() => undefined}
                        />
                        <Combobox
                            label="Combobox with create"
                            options={colours}
                            value={pick}
                            onChange={(v) => setPick(v)}
                            recent={[colours[1]]}
                            onCreate={(q) => notify.success(`Create ${q}`)}
                            clearable
                        />
                        <AsyncCombobox
                            label="Async combobox"
                            value={null}
                            onChange={() => undefined}
                            loadOptions={(q) =>
                                new Promise((resolve) =>
                                    window.setTimeout(
                                        () =>
                                            resolve(
                                                many.filter((o) =>
                                                    o.label.toLowerCase().includes(q.toLowerCase()),
                                                ),
                                            ),
                                        300,
                                    ),
                                )
                            }
                        />
                        <MultiSelect
                            label="Multi select (max 2)"
                            options={colours}
                            value={multi}
                            onChange={setMulti}
                            max={2}
                        />
                        <TagInput
                            label="Tags (paste comma separated)"
                            value={tags}
                            onChange={setTags}
                        />
                        <CheckboxField
                            checked={flag}
                            onChange={setFlag}
                            label="Checkbox"
                            description="With a description"
                        />
                        <CheckboxField
                            checked="indeterminate"
                            onChange={() => undefined}
                            label="Indeterminate"
                        />
                        <SwitchField
                            checked={flag}
                            onChange={setFlag}
                            label="Switch"
                            description="Toggles immediately"
                        />
                        <RadioGroupField
                            label="Radio group"
                            options={colours}
                            value={radio}
                            onChange={setRadio}
                        />
                        <SegmentedControl
                            label="Segmented"
                            value={seg}
                            onChange={setSeg}
                            options={[
                                { value: 'day', label: 'Day' },
                                { value: 'week', label: 'Week' },
                                { value: 'month', label: 'Month' },
                            ]}
                        />
                    </div>
                </Section>

                <Section title="Dates, times and durations">
                    <div className="grid gap-4 md:grid-cols-2">
                        <DatePicker
                            label="Date (holiday disabled)"
                            value={date}
                            onChange={setDate}
                            disabledDates={['2026-12-25', '2026-12-26']}
                        />
                        <DateRangePicker label="Date range" value={range} onChange={setRange} />
                        <TimePicker label="Time" value={time} onChange={setTime} step={15} hour12 />
                        <TimeRangePicker label="Working hours" value={times} onChange={setTimes} />
                        <DateTimePicker label="Date and time" value={when} onChange={setWhen} />
                        <DurationInput label="Duration" value={duration} onChange={setDuration} />
                        <ColorPicker
                            label="Colour (contrast warning)"
                            value={color}
                            onChange={setColor}
                            palette={['#0ea5e9', '#16a34a', '#fde047', '#dc2626']}
                        />
                    </div>
                    <FileDropzone
                        accept="image/*,.pdf,.csv"
                        maxSizeBytes={2 * 1024 * 1024}
                        upload={(_, onProgress) =>
                            new Promise((resolve) => {
                                let p = 0;
                                const t = window.setInterval(() => {
                                    p += 20;
                                    onProgress(p);
                                    if (p >= 100) {
                                        window.clearInterval(t);
                                        resolve(true);
                                    }
                                }, 150);
                            })
                        }
                    />
                </Section>

                <Section title="Display">
                    <div className="flex flex-wrap items-center gap-4">
                        <Avatar name="Wanjiru Kamau" />
                        <Avatar name="Otieno Odhiambo" size="lg" />
                        <AvatarGroup
                            people={[
                                { name: 'Jane A' },
                                { name: 'Brian K' },
                                { name: 'Amina W' },
                                { name: 'Peter O' },
                                { name: 'Mary N' },
                            ]}
                        />
                        <StatusPill label="Ready for collection" color="#16a34a" />
                        <StatusPill label="Overdue" color="#dc2626" />
                        <Kbd>⌘K</Kbd>
                        <span className="inline-flex items-center gap-1">
                            TOKEN-123
                            <CopyButton value="TOKEN-123" />
                        </span>
                        <RelativeTime value={new Date(Date.now() - 3600_000).toISOString()} />
                        <Money minor={125050} currency="KES" />
                        <PhoneText e164="+254712345678" />
                        <MaskedText
                            masked="•••• 5678"
                            canReveal
                            onReveal={() => Promise.resolve('0712 345 678')}
                        />
                        <HoverCard>
                            <HoverCardTrigger className="underline">Hover card</HoverCardTrigger>
                            <HoverCardContent>Person summary appears here.</HoverCardContent>
                        </HoverCard>
                        <Spinner />
                        <Progress value={60} className="w-32" />
                    </div>
                    <div className="grid gap-3 md:grid-cols-4">
                        <StatCard
                            label="Delivery rate"
                            value="97.2%"
                            delta={1.4}
                            sparkline={[90, 92, 95, 94, 97]}
                        />
                        <StatCard
                            label="No-show rate"
                            value="6.1%"
                            delta={2.3}
                            higherIsBetter={false}
                            sparkline={[4, 5, 6, 5, 6]}
                        />
                        <StatCard label="Unchanged" value="120" delta={0} />
                        <StatCard label="Loading" value="" loading />
                    </div>
                    <UrlTabs
                        tabs={[
                            {
                                value: 'overview',
                                label: 'Overview',
                                content: <p className="text-sm">Overview tab</p>,
                            },
                            {
                                value: 'messages',
                                label: 'Messages',
                                badge: 3,
                                content: <p className="text-sm">Messages tab</p>,
                            },
                        ]}
                    />
                    <Accordion type="single" collapsible>
                        <AccordionItem value="a">
                            <AccordionTrigger>Accordion</AccordionTrigger>
                            <AccordionContent>Hidden content</AccordionContent>
                        </AccordionItem>
                    </Accordion>
                </Section>

                <Section title="System hooks">
                    <SystemHooksDemo />
                </Section>

                <Section title="Feedback and states">
                    <Banner tone="info" title="Messaging is paused" dismissible>
                        Scheduled messages will wait until you resume.
                    </Banner>
                    <Banner tone="warning" title="Low credit">
                        About 3 days of SMS left.
                    </Banner>
                    <Banner tone="danger" title="Provider down">
                        Messages are failing over.
                    </Banner>
                    <div className="grid gap-4 md:grid-cols-3">
                        <EmptyState
                            title="No bookings yet"
                            description="Create the first one to start sending reminders."
                            action={<Button size="sm">New booking</Button>}
                        />
                        <ErrorState errorId="01J0EXAMPLE" onRetry={() => notify.info('Retrying')} />
                        <ForbiddenState />
                    </div>
                    <div className="grid gap-4 md:grid-cols-3">
                        <Skeletons.Card />
                        <Skeletons.Text />
                        <Skeletons.TableRows rows={3} columns={3} />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={() => notify.success('Saved')}>
                            Success toast
                        </Button>
                        <Button variant="outline" onClick={() => notify.error('Failed')}>
                            Error toast
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() =>
                                notify.undoable('Archived 3 records', 'Undo', () =>
                                    notify.info('Restored'),
                                )
                            }
                        >
                            Undo toast
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() =>
                                notify.promise(new Promise((r) => window.setTimeout(r, 800)), {
                                    loading: 'Sending…',
                                    success: 'Sent',
                                    error: 'Failed',
                                })
                            }
                        >
                            Promise toast
                        </Button>
                        <Button variant="outline" onClick={() => setDialog(true)}>
                            Responsive dialog
                        </Button>
                        <ConfirmDialog
                            trigger={
                                <Button variant="destructive" leftIcon={<Trash2 />}>
                                    Type-to-confirm
                                </Button>
                            }
                            title="Delete 120 records?"
                            confirmLabel="Delete"
                            confirmText="DELETE"
                            onConfirm={(close) => close()}
                        />
                    </div>
                    <ResponsiveDialog
                        open={dialog}
                        onOpenChange={setDialog}
                        title="Responsive dialog"
                        description="A drawer on phones, a dialog on desktops."
                    >
                        <Button onClick={() => setDialog(false)}>Close</Button>
                    </ResponsiveDialog>
                </Section>
            </div>
        </div>
    );
}
