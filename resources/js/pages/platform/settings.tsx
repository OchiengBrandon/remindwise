import { Head } from '@inertiajs/react';
import { PageHeader } from '@/components/layout/page-header';
import type { SettingRow } from '@/components/settings/setting-control';
import { SettingsEditor, type ScopeInfo } from '@/components/settings/settings-editor';
import { useTrans } from '@/lib/i18n';
import { update } from '@/routes/platform/settings';

export default function PlatformSettings({
    rows,
    scope,
    scopes,
    roles,
}: {
    rows: SettingRow[];
    scope: string;
    scopes: ScopeInfo;
    roles: string[];
}) {
    const __ = useTrans();

    return (
        <>
            <Head title={__('Platform settings')} />
            <div className="flex flex-col gap-5">
                <PageHeader
                    title={__('Platform settings')}
                    description={__(
                        'Defaults for every workspace. Workspaces can override what their settings allow.',
                    )}
                />
                <SettingsEditor
                    rows={rows}
                    scope={scope}
                    scopes={scopes}
                    roles={roles}
                    saveUrl={update.url()}
                />
            </div>
        </>
    );
}
