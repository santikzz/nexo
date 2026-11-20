import { SidebarGroup, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import { CURRENT_CHANGELOG_VERSION } from '@/pages/changelog';
import { Link, usePage } from '@inertiajs/react';
import { DropdownMenuItem, } from '@/components/ui/dropdown-menu';
import { RssIcon } from 'lucide-react';


export function ChangelogNav() {

    const url = usePage().url;
    const href = "/dashboard/changelog";

    const isActive = (href: string) => {
        return href.endsWith(url);
    }

    const hasNew = (() => {
        if (typeof window === 'undefined') return false; // SSR check
        const lastSeen = localStorage.getItem('lastSeenChangelogVersion');
        return lastSeen !== CURRENT_CHANGELOG_VERSION;
    })();

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarMenu>
                <SidebarMenuItem key='changelog'>
                    <SidebarMenuButton
                        asChild
                        isActive={isActive(href)}
                        tooltip={{ children: 'changelog' }}
                        className={cn('', hasNew && 'text-primary')}
                    >
                        <Link href={href} prefetch className='font-normal'>
                            <RssIcon />
                            <span>Changelog</span>
                            {hasNew && <span className='text-[10px]'>
                                (New changes)
                            </span>}
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    );
}


export function ChangelogDropdownItem() {

    const url = usePage().url;
    const href = "/dashboard/changelog";

    const isActive = (href: string) => {
        return href.endsWith(url);
    }

    const hasNew = (() => {
        if (typeof window === 'undefined') return false; // SSR check
        const lastSeen = localStorage.getItem('lastSeenChangelogVersion');
        return lastSeen !== CURRENT_CHANGELOG_VERSION;
    })();

    return (
        <DropdownMenuItem asChild>
            <Link href={href} prefetch className='font-normal'>
                <RssIcon />
                <span>Changelog</span>
                {hasNew && <span className='text-[10px]'>
                    (New changes)
                </span>}
            </Link>
        </DropdownMenuItem>
    )
}