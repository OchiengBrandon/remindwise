import { Download, PlusSquare, Share } from 'lucide-react';
import { useState, useSyncExternalStore } from 'react';
import { toast } from 'sonner';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useTrans } from '@/lib/i18n';
import { getState, isIosSafari, promptInstall, subscribe } from '@/lib/pwa';

const iosSafari = typeof navigator !== 'undefined' && isIosSafari(navigator.userAgent);

/**
 * "Install app" menu item: opens the browser's install dialog where offered, or on iPhone/iPad shows
 * how to add the app from the Share menu. Hidden once the app is installed.
 */
export function InstallAppItem({ className }: { className?: string }) {
    const __ = useTrans();
    const { canInstall, installed } = useSyncExternalStore(subscribe, getState, getState);
    const [help, setHelp] = useState(false);

    if (installed || (!canInstall && !iosSafari)) return null;

    const install = async () => {
        if (!canInstall) {
            setHelp(true);
            return;
        }
        if (await promptInstall())
            toast.success(__('Installed. Open it from your home screen or desktop.'));
    };

    return (
        <SidebarMenuItem>
            <SidebarMenuButton
                onClick={() => void install()}
                tooltip={__('Install app')}
                className={className}
            >
                <Download />
                <span>{__('Install app')}</span>
            </SidebarMenuButton>
            <Dialog open={help} onOpenChange={setHelp}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>{__('Add to your home screen')}</DialogTitle>
                        <DialogDescription>
                            {__('It opens full screen like any other app.')}
                        </DialogDescription>
                    </DialogHeader>
                    <ol className="grid gap-3 text-sm">
                        <li className="flex items-center gap-3">
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent">
                                <Share className="size-4" aria-hidden />
                            </span>
                            {__('Tap the Share button in Safari.')}
                        </li>
                        <li className="flex items-center gap-3">
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent">
                                <PlusSquare className="size-4" aria-hidden />
                            </span>
                            {__('Choose "Add to Home Screen", then "Add".')}
                        </li>
                    </ol>
                </DialogContent>
            </Dialog>
        </SidebarMenuItem>
    );
}
