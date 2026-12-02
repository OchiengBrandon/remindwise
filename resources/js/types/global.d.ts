import type { Auth } from '@/types/auth';
import type { RuntimeInfo } from '@/types/runtime';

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
            auth: Auth;
            sidebarOpen: boolean;
            runtime: RuntimeInfo;
            [key: string]: unknown;
        };
    }
}
