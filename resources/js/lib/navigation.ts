import { usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import {
    Bell,
    UserX,
    Mail,
    Building2,
    Repeat,
    Inbox,
    Send,
    FileText,
    Plug,
    RadioTower,
    Glasses,
    CalendarDays,
    ClipboardList,
    Tags,
    Contact,
    Globe,
    History,
    LayoutGrid,
    Settings,
    SlidersHorizontal,
    ShieldCheck,
    MessagesSquare,
    Users,
    UsersRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { useTerm } from '@/lib/terms';
import { toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as appointmentTypesIndex } from '@/routes/appointment-types';
import {
    calendar as appointmentsCalendar,
    today as appointmentsToday,
} from '@/routes/appointments';
import { index as auditIndex } from '@/routes/audit';
import { index as branchesIndex } from '@/routes/branches';
import { index as domainsIndex } from '@/routes/domains';
import { index as emailIndex } from '@/routes/email';
import { index as groupsIndex } from '@/routes/groups';
import { index as inboxIndex } from '@/routes/inbox';
import { index as ordersIndex } from '@/routes/orders';
import { index as notReceivedIndex } from '@/routes/not-received';
import { index as outboxIndex } from '@/routes/outbox';
import { index as peopleIndex } from '@/routes/people';
import { create as sendCreate } from '@/routes/send';
import { index as integrationsIndex } from '@/routes/integrations';
import { index as providersIndex } from '@/routes/providers';
import { index as recurringIndex } from '@/routes/recurring';
import { index as remindersIndex } from '@/routes/reminders';
import { index as templatesIndex } from '@/routes/templates';
import { index as rolesIndex } from '@/routes/roles';
import { index as usersIndex } from '@/routes/users';
import { index as workspaceSettingsIndex } from '@/routes/workspace-settings';

/** Sidebar section an entry belongs to; sections render in this order. */
export const NAV_GROUPS = ['workspace', 'messaging', 'admin'] as const;
export type NavGroup = (typeof NAV_GROUPS)[number];

/** Label (translated at render) and rail icon of each section. */
export const NAV_GROUP_META: Record<NavGroup, { label: string; icon: LucideIcon }> = {
    workspace: { label: 'Workspace', icon: LayoutGrid },
    messaging: { label: 'Messaging', icon: MessagesSquare },
    admin: { label: 'Administration', icon: SlidersHorizontal },
};

/**
 * The entry the current page belongs to: an exact match, else the entry whose path is the longest
 * prefix of the current path (so /people/123 belongs to People).
 */
export function activeEntry(entries: NavEntry[], currentPath: string): NavEntry | undefined {
    let best: NavEntry | undefined;
    let bestLength = -1;
    for (const entry of entries) {
        const path = new URL(toUrl(entry.href), 'http://x').pathname.replace(/\/$/, '');
        const matches = currentPath === path || currentPath.startsWith(`${path}/`);
        if (matches && path.length > bestLength) {
            best = entry;
            bestLength = path.length;
        }
    }
    return best;
}

export type NavEntry = {
    key: string;
    group: NavGroup;
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
    /** Count shown beside the entry (e.g. unread replies). */
    badge?: number;
    /** Second key of the "g <key>" go-to shortcut. */
    shortcut?: string;
};

/**
 * Workspace navigation shared by the sidebar, command palette, mobile tab bar and go-to shortcuts.
 * Built at render time so `{tenant}` resolves to the active workspace. Replaced by the DB-driven
 * `menus` tree when the metadata engine lands (M03-T13); entries keep the same shape.
 */
export function useNavigation(): NavEntry[] {
    const __ = useTrans();
    const can = useCan();
    const term = useTerm();
    const inboxUnread = usePage().props.inbox_unread;
    const entries: (NavEntry | false)[] = [
        {
            key: 'dashboard',
            group: 'workspace',
            title: __('Dashboard'),
            href: dashboard(),
            icon: LayoutGrid,
            shortcut: 'd',
        },
        can('appointments.manage') && {
            key: 'today',
            group: 'workspace',
            title: __('Today'),
            href: appointmentsToday(),
            icon: ClipboardList,
            shortcut: 't',
        },
        can('appointments.manage') && {
            key: 'calendar',
            group: 'workspace',
            title: __('Calendar'),
            href: appointmentsCalendar(),
            icon: CalendarDays,
            shortcut: 'c',
        },
        can('records.view') && {
            key: 'people',
            group: 'workspace',
            title: term('person', true),
            href: peopleIndex(),
            icon: Contact,
            shortcut: 'p',
        },
        can('records.view') && {
            key: 'orders',
            group: 'workspace',
            title: term('order', true),
            href: ordersIndex(),
            icon: Glasses,
            shortcut: 'o',
        },
        can('records.view') && {
            key: 'groups',
            group: 'workspace',
            title: __('Groups'),
            href: groupsIndex(),
            icon: UsersRound,
        },
        can('users.manage') && {
            key: 'users',
            group: 'admin',
            title: __('Users'),
            href: usersIndex(),
            icon: Users,
            shortcut: 'u',
        },
        can('roles.manage') && {
            key: 'roles',
            group: 'admin',
            title: __('Roles'),
            href: rolesIndex(),
            icon: ShieldCheck,
            shortcut: 'r',
        },
        can('settings.manage') && {
            key: 'branches',
            group: 'admin',
            title: __('Branches'),
            href: branchesIndex(),
            icon: Building2,
            shortcut: 'b',
        },
        can('inbox.manage') && {
            key: 'inbox',
            group: 'messaging',
            title: __('Inbox'),
            href: inboxIndex(),
            icon: MessagesSquare,
            shortcut: 'i',
            badge: inboxUnread,
        },
        can('messages.send') && {
            key: 'send',
            group: 'messaging',
            title: __('Send SMS'),
            href: sendCreate(),
            icon: Send,
            shortcut: 'm',
        },
        can('messages.view_log') && {
            key: 'outbox',
            group: 'messaging',
            title: __('Message log'),
            href: outboxIndex(),
            icon: Inbox,
            shortcut: 'l',
        },
        can('messages.view_log') && {
            key: 'not-received',
            group: 'messaging',
            title: __('Not received'),
            href: notReceivedIndex(),
            icon: UserX,
        },
        can('workflows.view') && {
            key: 'reminders',
            group: 'messaging',
            title: __('Reminders'),
            href: remindersIndex(),
            icon: Bell,
            shortcut: 'n',
        },
        can('recurring.manage') && {
            key: 'recurring',
            group: 'messaging',
            title: __('Recurring messages'),
            href: recurringIndex(),
            icon: Repeat,
        },
        can('templates.manage') && {
            key: 'templates',
            group: 'messaging',
            title: __('SMS templates'),
            href: templatesIndex(),
            icon: FileText,
        },
        can('providers.manage') && {
            key: 'providers',
            group: 'messaging',
            title: __('SMS providers'),
            href: providersIndex(),
            icon: RadioTower,
        },
        can('providers.manage') && {
            key: 'email',
            group: 'messaging',
            title: __('Email'),
            href: emailIndex(),
            icon: Mail,
        },
        can('integrations.manage') && {
            key: 'integrations',
            group: 'admin',
            title: __('Integrations'),
            href: integrationsIndex(),
            icon: Plug,
        },
        can('settings.manage') && {
            key: 'appointment-types',
            group: 'admin',
            title: __(':term types', { term: term('appointment') }),
            href: appointmentTypesIndex(),
            icon: Tags,
        },
        can('settings.manage') && {
            key: 'domains',
            group: 'admin',
            title: __('Domains'),
            href: domainsIndex(),
            icon: Globe,
        },
        {
            key: 'settings',
            group: 'admin',
            title: __('Settings'),
            href: workspaceSettingsIndex(),
            icon: Settings,
            shortcut: 's',
        },
        can('audit.view') && {
            key: 'audit',
            group: 'admin',
            title: __('Audit log'),
            href: auditIndex(),
            icon: History,
            shortcut: 'a',
        },
    ];

    return entries.filter((e): e is NavEntry => e !== false);
}

const FAVOURITES_KEY = 'rw.sidebar.favourites';

/** Pinned sidebar entries (a per-viewer convenience kept in localStorage). */
export function readFavourites(): string[] {
    try {
        const raw = window.localStorage.getItem(FAVOURITES_KEY);
        const parsed: unknown = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed)
            ? parsed.filter((v): v is string => typeof v === 'string')
            : [];
    } catch {
        return [];
    }
}

export function writeFavourites(keys: string[]): void {
    try {
        window.localStorage.setItem(FAVOURITES_KEY, JSON.stringify(keys));
    } catch {
        // Storage unavailable (private mode): favourites simply don't persist.
    }
}

export function toggleFavourite(current: string[], key: string): string[] {
    return current.includes(key) ? current.filter((k) => k !== key) : [...current, key];
}

export function moveFavourite(current: string[], key: string, toIndex: number): string[] {
    const without = current.filter((k) => k !== key);
    without.splice(Math.max(0, Math.min(toIndex, without.length)), 0, key);
    return without;
}
