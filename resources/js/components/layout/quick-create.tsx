import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { toUrl } from '@/lib/utils';
import { create as createRole } from '@/routes/roles';
import { index as usersIndex } from '@/routes/users';

/** "+" menu of quick-create actions the user is allowed to perform (menu location topbar_quick_create from M03). */
export function QuickCreate() {
    const __ = useTrans();
    const can = useCan();
    const items = [
        can('users.manage') && {
            key: 'invite',
            label: __('Invite user'),
            href: toUrl(usersIndex()),
        },
        can('roles.manage') && { key: 'role', label: __('New role'), href: toUrl(createRole()) },
    ].filter((i): i is { key: string; label: string; href: string } => i !== false);

    if (items.length === 0) return null;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button size="icon" className="size-10" aria-label={__('Create new')}>
                    <Plus className="size-5" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuLabel>{__('Create new')}</DropdownMenuLabel>
                {items.map((item) => (
                    <DropdownMenuItem key={item.key} onSelect={() => router.visit(item.href)}>
                        {item.label}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
