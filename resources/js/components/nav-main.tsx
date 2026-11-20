import { NavBadge, NavBadgeDot } from '@/components/nav-badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Separator } from '@/components/ui/separator';
import { SidebarGroup, SidebarMenu, SidebarMenuAction, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { groupDestinations, useSidebarLinks, type Destination } from '@/hooks/use-sidebar-links';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Ellipsis, MoreHorizontal, Pin, PinOff, Settings2 } from 'lucide-react';

const CUSTOMIZE_HREF = '/settings/sidebar';

// about the most rows that fit a laptop screen in one column of the more menu
const MORE_ONE_COLUMN_MAX = 12;

const MENU_ROW = 'flex h-8 items-center gap-2 rounded-md px-2 text-sm outline-hidden transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring';

export function NavMain() {
    const { url, props } = usePage<SharedData>();
    const path = url.split('?')[0];
    const { all, pinned, hide, pin } = useSidebarLinks();
    const pinnedKeys = pinned.map((item) => item.key);
    const togglePin = (key: string) => (pinnedKeys.includes(key) ? hide(key) : pin(key));

    // a link owns its whole subtree (vault/{id}, timesheet/{user}, ...) unless it is exact
    const isActive = (item: Destination) => path === item.href || (!item.exact && path.startsWith(`${item.href}/`));

    // rows keep pr-8, the room for the options button, so every count in the sidebar
    // sits in one column
    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarMenu>
                {pinned.map((item) => {
                    const label = t(item.label);
                    const count = item.count ? props.navCounts?.[item.count] : undefined;

                    return (
                        <SidebarMenuItem key={item.key}>
                            <SidebarMenuButton asChild isActive={isActive(item)} tooltip={label} className="relative pr-8">
                                <Link href={item.href} prefetch>
                                    <item.icon />
                                    <span className="truncate">{label}</span>
                                    <NavBadge count={count} />
                                    <span className="hidden group-data-[collapsible=icon]:block">
                                        <NavBadgeDot count={count} />
                                    </span>
                                </Link>
                            </SidebarMenuButton>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <SidebarMenuAction showOnHover aria-label={t('dashboard:link_options', { name: label })} title={t('projects:options')}>
                                        <MoreHorizontal />
                                    </SidebarMenuAction>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent side="right" align="start">
                                    <DropdownMenuItem onClick={() => hide(item.key)}>
                                        <PinOff />
                                        <span>{t('dashboard:unpin')}</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <Link href={CUSTOMIZE_HREF}>
                                            <Settings2 />
                                            <span>{t('dashboard:customize_sidebar')}</span>
                                        </Link>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </SidebarMenuItem>
                    );
                })}
                <NavMore items={all} pinnedKeys={pinnedKeys} onTogglePin={togglePin} />
            </SidebarMenu>
        </SidebarGroup>
    );
}

interface NavMoreProps {
    items: Destination[];
    pinnedKeys: string[];
    onTogglePin: (key: string) => void;
}

// every link the person may open, pinned or not, so the sidebar is customized in one
// place and a row never jumps away when its pin changes. it cannot be hidden, so nothing
// the person may open gets lost.
function NavMore({ items, pinnedKeys, onTogglePin }: NavMoreProps) {
    const { navCounts } = usePage<SharedData>().props;
    const { state, isMobile } = useSidebar();
    const label = t('dashboard:more');
    const countOf = (item: Destination) => (item.count ? navCounts?.[item.count] : undefined);
    // the dot only flags a count the sidebar does not already show
    const waiting = items.some((item) => !pinnedKeys.includes(item.key) && (countOf(item) ?? 0) > 0);
    // ponytail: two balanced columns keep about 25 links on a laptop screen without a scroll,
    // add a filter field at the top when the list outgrows that
    const twoColumns = !isMobile && items.length > MORE_ONE_COLUMN_MAX;

    return (
        <SidebarMenuItem>
            <Popover>
                <Tooltip>
                    <TooltipTrigger asChild>
                        <PopoverTrigger asChild>
                            <SidebarMenuButton className="relative pr-8 text-muted-foreground hover:text-sidebar-foreground">
                                <Ellipsis />
                                <span className="truncate">{label}</span>
                                <NavBadge attention={waiting} />
                                <span className="hidden group-data-[collapsible=icon]:block">
                                    <NavBadgeDot attention={waiting} />
                                </span>
                            </SidebarMenuButton>
                        </PopoverTrigger>
                    </TooltipTrigger>
                    <TooltipContent side="right" align="center" hidden={state !== 'collapsed' || isMobile}>
                        {label}
                    </TooltipContent>
                </Tooltip>
                <PopoverContent
                    side={isMobile ? 'bottom' : 'right'}
                    align="start"
                    sideOffset={12}
                    collisionPadding={16}
                    className={`flex max-h-[calc(100dvh-2rem)] flex-col p-1 ${twoColumns ? 'w-124' : 'w-64'}`}
                >
                    {/* the columns sit inside the scroll box: a height limit on the column box
                        itself would add columns to the side instead of scrolling */}
                    <div className="min-h-0 overflow-y-auto">
                        <div className={twoColumns ? 'columns-2 gap-2' : undefined}>
                            {groupDestinations(items).map((group) => (
                                <div key={group.group} className="break-inside-avoid pb-1">
                                    <p className="px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground">{t(group.label)}</p>
                                    <ul>
                                        {group.items.map((item) => {
                                            const name = t(item.label);
                                            const pinned = pinnedKeys.includes(item.key);
                                            const action = pinned ? t('dashboard:unpin_from_sidebar', { name }) : t('dashboard:pin_to_sidebar', { name });
                                            return (
                                                <li key={item.key} className="flex items-center gap-1">
                                                    <Link href={item.href} prefetch className={`${MENU_ROW} min-w-0 flex-1`}>
                                                        <item.icon className="size-4 shrink-0 text-muted-foreground" />
                                                        <span className="truncate">{name}</span>
                                                        <NavBadge count={countOf(item)} />
                                                    </Link>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className={`shrink-0 ${pinned ? 'text-foreground' : 'text-muted-foreground hover:text-foreground'}`}
                                                        onClick={() => onTogglePin(item.key)}
                                                        aria-pressed={pinned}
                                                        aria-label={action}
                                                        title={action}
                                                    >
                                                        <Pin className="size-4" fill={pinned ? 'currentColor' : 'none'} />
                                                    </Button>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </div>
                            ))}
                        </div>
                    </div>
                    <Separator className="my-1" />
                    <Link href={CUSTOMIZE_HREF} className={MENU_ROW}>
                        <Settings2 className="size-4 shrink-0 text-muted-foreground" />
                        {t('dashboard:customize_sidebar')}
                    </Link>
                </PopoverContent>
            </Popover>
        </SidebarMenuItem>
    );
}
