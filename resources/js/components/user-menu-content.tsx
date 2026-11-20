import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout } from '@/routes';
import { SharedData, type User } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { LifeBuoy, LogOut, ShieldCheck, UserIcon } from 'lucide-react';
import { ChangelogDropdownItem } from './changelog-nav';
import { firstAdminTabHref } from '@/components/admin/admin-settings-layout';

interface UserMenuContentProps {
    user: User;
}

export function UserMenuContent({ user }: UserMenuContentProps) {

    const { auth } = usePage<SharedData>().props;
    const settingsHref = firstAdminTabHref(auth.user);

    const cleanup = useMobileNavigation();

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link className="block w-full" href="/settings/profile" as="button" prefetch onClick={cleanup}>
                        <UserIcon className="mr-2" />
                        {t('settings:personal.title')}
                    </Link>
                </DropdownMenuItem>

                {settingsHref && (
                    <DropdownMenuItem asChild>
                        <Link
                            className="block w-full"
                            href={settingsHref}
                            as="button"
                            prefetch
                            onClick={cleanup}
                        >
                            <ShieldCheck className="mr-2" />
                            {t('admin:title')}
                        </Link>
                    </DropdownMenuItem>
                )}

                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full"
                        href="/dashboard/help"
                        as="button"
                        prefetch
                        onClick={cleanup}
                    >
                        <LifeBuoy className="mr-2" />
                        {t('dashboard:help')}
                    </Link>
                </DropdownMenuItem>
                <ChangelogDropdownItem />

            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full"
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut className="mr-2" />
                    {t('auth:logout')}
                </Link>
            </DropdownMenuItem>
        </>
    );
}
