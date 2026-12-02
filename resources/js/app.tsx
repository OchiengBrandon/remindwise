import { createInertiaApp, router } from '@inertiajs/react';
import { PageLoader } from '@/components/system/page-loader';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PlatformLayout from '@/layouts/platform-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { syncTenantUrlDefaults } from '@/lib/tenant-url-defaults';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('dev/'):
                return null;
            case name.startsWith('platform/auth/'):
                return AuthLayout;
            case name.startsWith('platform/'):
                return PlatformLayout;
            case name.startsWith('auth/'):
            case name.startsWith('workspaces/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                <PageLoader />
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    // Replaced by <PageLoader /> (themed, delayed, prefetch-aware).
    progress: false,
});

// Keep Wayfinder's {tenant} default pointing at the active workspace on every visit.
router.on('navigate', (event) => {
    syncTenantUrlDefaults(event.detail.page.props.tenant);
});

// This will set light / dark mode on load...
initializeTheme();
