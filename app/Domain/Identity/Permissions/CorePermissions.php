<?php

declare(strict_types=1);

namespace App\Domain\Identity\Permissions;

/**
 * Initial permission set (spec 01 §3). Each later module registers its own additions in its
 * service provider. Labels are default UI text (en/sw); operators can customise them.
 */
final class CorePermissions
{
    /** @var array<string, array{0: string, 1: string, 2: string}> name => [group, en, sw] */
    private const array PERMISSIONS = [
        'dashboard.view' => ['general', 'View dashboard', 'Kuona dashibodi'],
        'records.view' => ['records', 'View records', 'Kuona rekodi'],
        'records.create' => ['records', 'Create records', 'Kuunda rekodi'],
        'records.edit' => ['records', 'Edit records', 'Kuhariri rekodi'],
        'records.delete' => ['records', 'Delete records', 'Kufuta rekodi'],
        'records.export' => ['records', 'Export records', 'Kuhamisha rekodi nje'],
        'records.import' => ['records', 'Import records', 'Kuingiza rekodi'],
        'records.merge' => ['records', 'Merge duplicate records', 'Kuunganisha rekodi zinazojirudia'],
        'clinical.view' => ['clinical', 'View clinical information', 'Kuona taarifa za kitabibu'],
        'clinical.edit' => ['clinical', 'Edit clinical information', 'Kuhariri taarifa za kitabibu'],
        'appointments.manage' => ['scheduling', 'Manage appointments', 'Kusimamia miadi'],
        'messages.send' => ['messaging', 'Send messages', 'Kutuma ujumbe'],
        'messages.send_bulk' => ['messaging', 'Send bulk messages and campaigns', 'Kutuma ujumbe kwa wingi na kampeni'],
        'messages.view_log' => ['messaging', 'View message log', 'Kuona kumbukumbu za ujumbe'],
        'messages.delete' => ['messaging', 'Delete failed messages from the log', 'Kufuta ujumbe ulioshindwa kwenye kumbukumbu'],
        'inbox.manage' => ['messaging', 'Manage the inbox', 'Kusimamia sanduku la ujumbe'],
        'templates.manage' => ['messaging', 'Manage templates', 'Kusimamia violezo'],
        'workflows.view' => ['automation', 'View workflows', 'Kuona mitiririko ya kazi'],
        'workflows.edit' => ['automation', 'Edit workflows', 'Kuhariri mitiririko ya kazi'],
        'workflows.publish' => ['automation', 'Publish workflows', 'Kuchapisha mitiririko ya kazi'],
        'workflows.runs.manage' => ['automation', 'Manage workflow runs', 'Kusimamia utekelezaji wa mitiririko'],
        'recurring.manage' => ['automation', 'Manage recurring messages', 'Kusimamia ujumbe unaojirudia'],
        'integrations.manage' => ['integrations', 'Manage integrations', 'Kusimamia miunganisho'],
        'providers.manage' => ['integrations', 'Manage SMS providers', 'Kusimamia watoa huduma wa SMS'],
        'email.manage' => ['integrations', 'Manage email setup', 'Kusimamia mipangilio ya barua pepe'],
        'settings.manage' => ['administration', 'Manage settings', 'Kusimamia mipangilio'],
        'users.manage' => ['administration', 'Manage users', 'Kusimamia watumiaji'],
        'roles.manage' => ['administration', 'Manage roles', 'Kusimamia majukumu'],
        'billing.view' => ['billing', 'View billing', 'Kuona malipo'],
        'billing.manage' => ['billing', 'Manage billing', 'Kusimamia malipo'],
        'reports.view' => ['reports', 'View reports', 'Kuona ripoti'],
        'reports.manage' => ['reports', 'Manage reports', 'Kusimamia ripoti'],
        'audit.view' => ['administration', 'View audit log', 'Kuona kumbukumbu za ukaguzi'],
        'api_tokens.manage' => ['administration', 'Manage API tokens', 'Kusimamia tokeni za API'],
        'privacy.manage' => ['administration', 'Manage privacy requests', 'Kusimamia maombi ya faragha'],
    ];

    /** @var array<string, array{0: string, 1: string}> group => [en, sw] */
    private const array GROUPS = [
        'general' => ['General', 'Jumla'],
        'records' => ['Records', 'Rekodi'],
        'clinical' => ['Clinical', 'Kitabibu'],
        'scheduling' => ['Scheduling', 'Ratiba'],
        'messaging' => ['Messaging', 'Ujumbe'],
        'automation' => ['Automation', 'Otomatiki'],
        'integrations' => ['Integrations', 'Miunganisho'],
        'billing' => ['Billing', 'Malipo'],
        'reports' => ['Reports', 'Ripoti'],
        'administration' => ['Administration', 'Utawala'],
    ];

    public static function register(PermissionRegistry $registry): void
    {
        foreach (self::GROUPS as $key => [$en, $sw]) {
            $registry->registerGroup($key, ['en' => $en, 'sw' => $sw]);
        }

        foreach (self::PERMISSIONS as $name => [$group, $en, $sw]) {
            $registry->register($name, $group, ['en' => $en, 'sw' => $sw]);
        }
    }
}
