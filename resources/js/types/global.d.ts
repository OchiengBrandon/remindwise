import type { Auth } from '@/types/auth';
import type { Translations } from '@/lib/i18n';
import type { RuntimeInfo } from '@/types/runtime';
import type { CurrentTenant, WorkspaceSummary } from '@/types/tenancy';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars -- must match React's generic signature for declaration merging
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            brand: { logo: string | null; support_email: string | null };
            auth: Auth;
            sidebarOpen: boolean;
            pwa: { enabled: boolean; update_minutes: number };
            runtime: RuntimeInfo;
            locale: string;
            translations: Translations;
            tenant: CurrentTenant | null;
            workspaces: WorkspaceSummary[];
            can: string[];
            features: string[];
            terms: Record<
                'person' | 'appointment' | 'order' | 'practitioner',
                { one: string; other: string }
            >;
            locales: string[];
            inbox_unread: number;
            branch_switcher: {
                current: string | null;
                options: { id: string; name: string }[];
            } | null;
            notifications_unread: number;
            session_lifetime_minutes: number | null;
            impersonation: {
                operator: string | null;
                user: string | null;
                expires_at: string;
            } | null;
            operator: {
                id: string;
                name: string;
                email: string;
                role: string;
                abilities: string[];
            } | null;
            map: {
                tile_url: string;
                attribution: string;
                default_center: { lat: number; lng: number };
            };
            [key: string]: unknown;
        };
    }
}
