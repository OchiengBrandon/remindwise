import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';

export const GROUP_PREFIX = 'group:';

/** Label for an audience value: a named rule (translated) or `group:<id>` (the group's name). */
export function useAudienceLabel(
    groupNames: Record<string, string> = {},
): (value: string) => string {
    const __ = useTrans();
    const term = useTerm();

    return (value: string) =>
        value.startsWith(GROUP_PREFIX)
            ? (groupNames[value.slice(GROUP_PREFIX.length)] ?? __('Deleted group'))
            : __(`audience.${value}`, {
                  term: term('person', true).toLowerCase(),
                  appointment: term('appointment').toLowerCase(),
              });
}
