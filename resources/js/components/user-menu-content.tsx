import { Link, router, usePage } from '@inertiajs/react';
import { Languages, LogOut, Monitor, Moon, Settings, Sparkles, Sun } from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { useTrans } from '@/lib/i18n';
import { logout } from '@/routes';
import { locale as localeRoute } from '@/routes/preferences';
import { changelog } from '@/routes';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

/** User menu: profile, theme, interface language, sign out (spec 23 §2). */
export function UserMenuContent({ user }: { user: User }) {
    const __ = useTrans();
    const cleanup = useMobileNavigation();
    const { locale, locales } = usePage().props;
    const { appearance, updateAppearance } = useAppearance();

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={edit()}
                        prefetch
                        onClick={cleanup}
                    >
                        <Settings className="me-2" />
                        {__('Profile & security')}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={changelog()}
                        onClick={cleanup}
                    >
                        <Sparkles className="me-2" />
                        {__("What's new")}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuSub>
                    <DropdownMenuSubTrigger>
                        <Sun className="me-2 size-4" />
                        {__('Theme')}
                    </DropdownMenuSubTrigger>
                    <DropdownMenuSubContent>
                        <DropdownMenuRadioGroup
                            value={appearance}
                            onValueChange={(v) => updateAppearance(v as Appearance)}
                        >
                            <DropdownMenuRadioItem value="light">
                                <Sun className="me-2 size-4" />
                                {__('Light')}
                            </DropdownMenuRadioItem>
                            <DropdownMenuRadioItem value="dark">
                                <Moon className="me-2 size-4" />
                                {__('Dark')}
                            </DropdownMenuRadioItem>
                            <DropdownMenuRadioItem value="system">
                                <Monitor className="me-2 size-4" />
                                {__('System')}
                            </DropdownMenuRadioItem>
                        </DropdownMenuRadioGroup>
                    </DropdownMenuSubContent>
                </DropdownMenuSub>
                <DropdownMenuSub>
                    <DropdownMenuSubTrigger>
                        <Languages className="me-2 size-4" />
                        {__('Language')}
                    </DropdownMenuSubTrigger>
                    <DropdownMenuSubContent>
                        <DropdownMenuRadioGroup
                            value={locale}
                            onValueChange={(v) =>
                                router.put(
                                    localeRoute.url(),
                                    { locale: v },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {locales.map((code) => (
                                <DropdownMenuRadioItem key={code} value={code}>
                                    {__(`language.${code}`)}
                                </DropdownMenuRadioItem>
                            ))}
                        </DropdownMenuRadioGroup>
                    </DropdownMenuSubContent>
                </DropdownMenuSub>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer"
                    href={logout()}
                    as="button"
                    onClick={() => {
                        cleanup();
                        router.flushAll();
                    }}
                    data-test="logout-button"
                >
                    <LogOut className="me-2" />
                    {__('Sign out')}
                </Link>
            </DropdownMenuItem>
        </>
    );
}
