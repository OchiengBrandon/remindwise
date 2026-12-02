export type AppointmentRow = {
    id: string;
    person_id: string;
    person_name: string | null;
    person_phone: string | null;
    type_id: string | null;
    type: string | null;
    color: string | null;
    practitioner_id: string | null;
    practitioner: string | null;
    starts_at: string;
    ends_at: string;
    duration_minutes: number;
    status: string;
    confirmation_status: string;
    notes: string | null;
};

export type StatusDef = { key: string; label: string; color: string; stage: string };

export type SchedulingOptions = {
    types: { id: string; name: string; duration_minutes: number; color: string }[];
    statuses: StatusDef[];
    practitioners: { id: string; name: string }[];
    cancellation_reasons: { value: string; label: string }[];
};

/** "2026-12-02T09:30" in the browser's zone for <input type="datetime-local">. */
export function toLocalInput(iso: string): string {
    const d = new Date(iso);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}
