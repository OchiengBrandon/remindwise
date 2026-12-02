import { Head } from '@inertiajs/react';
import type { AuditFilters } from '@/components/data/audit-log';
import { AuditLog } from '@/components/data/audit-log';
import Heading from '@/components/heading';
import { useTrans } from '@/lib/i18n';
import { index } from '@/routes/platform/audit';

type Props = {
    entries: React.ComponentProps<typeof AuditLog>['entries'];
    filters: AuditFilters;
    subject_types: string[];
    events: string[];
    actors: { id: string; name: string }[];
};

export default function PlatformAudit({ entries, filters, subject_types, events, actors }: Props) {
    const __ = useTrans();

    return (
        <>
            <Head title={__('Audit log')} />
            <div className="flex flex-col gap-5">
                <Heading
                    title={__('Audit log')}
                    description={__('Operator actions and changes across all workspaces.')}
                />
                <AuditLog
                    url={index.url()}
                    entries={entries}
                    filters={filters}
                    subjectTypes={subject_types}
                    events={events}
                    actors={actors}
                />
            </div>
        </>
    );
}
