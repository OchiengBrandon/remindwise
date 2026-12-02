import { router, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown, LayoutGrid } from 'lucide-react';
import { toast } from 'sonner';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useTrans } from '@/lib/i18n';
import { index as workspacesIndex, switchMethod } from '@/routes/workspaces';

/** Workspace (tenant) switcher shown at the top of the sidebar (spec 18 §2). */
export function TenantSwitcher() {
    const { tenant, workspaces } = usePage().props;
    const __ = useTrans();

    if (!tenant) {
        return null;
    }

    const switchTo = (slug: string) => {
        if (slug === tenant.slug && tenant.in_context) {
            return;
        }

        router.post(
            switchMethod.url(slug),
            {},
            {
                onError: () => toast.error(__('Could not open the workspace. Please try again.')),
            },
        );
    };

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            className="data-[state=open]:bg-sidebar-accent"
                            aria-label={__('Switch workspace')}
                        >
                            <span className="flex aspect-square size-8 items-center justify-center rounded-md bg-primary text-xs font-semibold text-primary-foreground">
                                {tenant.name.slice(0, 2).toUpperCase()}
                            </span>
                            <span className="grid min-w-0 flex-1 text-start text-sm leading-tight">
                                <span className="truncate font-semibold" title={tenant.name}>
                                    {tenant.name}
                                </span>
                                <span className="truncate text-xs text-muted-foreground">
                                    {tenant.slug}
                                </span>
                            </span>
                            <ChevronsUpDown className="ms-auto size-4" aria-hidden />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent className="min-w-56" align="start">
                        <DropdownMenuLabel className="text-xs text-muted-foreground">
                            {__('Workspaces')}
                        </DropdownMenuLabel>
                        {workspaces.map((workspace) => (
                            <DropdownMenuItem
                                key={workspace.id}
                                onSelect={() => switchTo(workspace.slug)}
                            >
                                <span className="truncate">{workspace.name}</span>
                                {workspace.id === tenant.id && (
                                    <Check className="ms-auto size-4" aria-hidden />
                                )}
                            </DropdownMenuItem>
                        ))}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            onSelect={() =>
                                router.visit(workspacesIndex.url({ query: { choose: 1 } }))
                            }
                        >
                            <LayoutGrid className="size-4" aria-hidden />
                            {__('All workspaces')}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
