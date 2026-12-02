import { usePage } from '@inertiajs/react';

export type TermKey = 'person' | 'appointment' | 'order' | 'practitioner';

/** Business wording from terminology settings: `term('person')` → "Patient", `term('person', true)` → "Patients". */
export function useTerm(): (key: TermKey, plural?: boolean) => string {
    const terms = usePage().props.terms;
    return (key, plural = false) => terms?.[key]?.[plural ? 'other' : 'one'] ?? key;
}
