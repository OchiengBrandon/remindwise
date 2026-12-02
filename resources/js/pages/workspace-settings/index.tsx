import { Head, router } from '@inertiajs/react';
import { PageHeader } from '@/components/layout/page-header';
import type { SettingRow } from '@/components/settings/setting-control';
import { SettingsEditor, type ScopeInfo } from '@/components/settings/settings-editor';
import { useTrans } from '@/lib/i18n';
import { index, update } from '@/routes/workspace-settings';

export default function WorkspaceSettings({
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
            <Head title={__('Settings')} />
            <div className="flex flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title={__('Settings')}
                    description={__(
                        'Values set here override the platform defaults; branch and personal values override the workspace.',
                    )}
                />
                <SettingsEditor
                    key={scope}
                    rows={rows}
                    scope={scope}
                    scopes={scopes}
                    roles={roles}
                    saveUrl={update.url()}
                    switchScope={(next) =>
                        router.get(index.url(undefined, { query: { scope: next } }))
                    }
                />
            </div>
        </>
    );
}
