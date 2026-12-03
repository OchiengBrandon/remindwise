import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { MobileTabBar } from '@/components/layout/mobile-tab-bar';
import { AppUpdatePrompt } from '@/components/system/app-update-prompt';
import { OfflineBanner } from '@/components/system/offline-banner';
import { SessionExpiryModal } from '@/components/system/session-expiry-modal';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: AppLayoutProps) {
    return (
        <>
            <ImpersonationBanner />
            <OfflineBanner />
            <AppUpdatePrompt />
            <SessionExpiryModal />
            <AppShell variant="sidebar">
                <AppSidebar />
                <AppContent variant="sidebar" className="min-w-0 overflow-x-clip bg-background">
                    <AppSidebarHeader breadcrumbs={breadcrumbs} />
                    <div className="flex min-h-0 flex-1 flex-col pb-16 md:pb-0">{children}</div>
                </AppContent>
                <MobileTabBar />
            </AppShell>
        </>
    );
}
