import { createInertiaApp, router } from '@inertiajs/react';
import { PageLoader } from '@/components/system/page-loader';
import { Toaster } from '@/components/ui/sonner';
import { toast } from 'sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PlatformLayout from '@/layouts/platform-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { startPwa, syncPwaLocale } from '@/lib/pwa';
import { syncTenantUrlDefaults } from '@/lib/tenant-url-defaults';
import { translate } from '@/lib/i18n';

// Product name from platform settings (shared `name` prop); kept current on every visit.
let appName = '';
let translations: Record<string, string> = {};

void createInertiaApp({
    title: (title) => (title && appName ? `${title} - ${appName}` : title || appName),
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
    withApp(app, { page }) {
        appName = page.props.name;
        translations = page.props.translations;
        startPwa({
            enabled: page.props.pwa.enabled,
            updateMinutes: page.props.pwa.update_minutes,
            locale: page.props.locale,
        });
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
    appName = event.detail.page.props.name;
    translations = event.detail.page.props.translations;
    syncPwaLocale(event.detail.page.props.locale);
    syncTenantUrlDefaults(event.detail.page.props.tenant);
});

// Lost connection mid-click: say so plainly instead of an error screen; the page stays as it was.
router.on('networkError', (event) => {
    event.preventDefault();
    toast.error(
        navigator.onLine
            ? translate(translations, 'Could not reach the server. Please try again.')
            : translate(translations, 'You are offline. Check your connection and try again.'),
        { id: 'network-error' },
    );
});

// This will set light / dark mode on load...
initializeTheme();
