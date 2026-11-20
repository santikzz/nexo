import { router, usePage } from '@inertiajs/react';
import {
    ChevronRight,
    File,
    FileText,
    FolderKanban,
    KanbanSquare,
    LifeBuoy,
    MessageSquareWarning,
    Plus,
    RssIcon,
    Settings,
    Sparkles,
    Users,
} from 'lucide-react';
import { useEffect, useMemo, useState, type ComponentType } from 'react';

import {
    CommandDialog,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import { cn } from '@/lib/utils';
import { ADMIN_GROUPS, firstAdminTabHref } from '@/components/admin/admin-settings-layout';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { WORK_DESTINATIONS } from '@/hooks/use-sidebar-links';
import { SETTINGS_TABS } from '@/layouts/settings/layout';
import type { SharedData } from '@/types';
import { RESULT_GROUPS, useGlobalSearch, type ResultGroup } from './use-global-search';

type Icon = ComponentType<{ className?: string }>;

interface NavTarget {
    label: string;
    href: string;
    icon: Icon;
    permission?: string;
    // shown before the label ("administration › users"); these targets only appear while typing
    parent?: string;
}

const NAV_TARGETS: NavTarget[] = [
    ...WORK_DESTINATIONS,
    // the sidebar lists the projects themselves, so the index is only a palette target
    { label: 'dashboard:projects', href: '/dashboard/projects', icon: FolderKanban },
    { label: 'settings:personal.title', href: '/settings/profile', icon: Settings },
    { label: 'command:changelog', href: '/dashboard/changelog', icon: RssIcon },
    { label: 'dashboard:help', href: '/dashboard/help', icon: LifeBuoy },
];

// every administration module and personal settings tab, from the lists their layouts use
const SECTION_TARGETS: NavTarget[] = [
    ...ADMIN_GROUPS.flatMap((group) =>
        group.tabs.map((tab) => ({
            label: tab.label,
            href: `/dashboard/admin/${tab.key}`,
            icon: tab.icon,
            permission: tab.permission,
            parent: 'admin:title',
        })),
    ),
    ...SETTINGS_TABS.map((tab) => ({ ...tab, parent: 'settings:personal.title' })),
];

// per-project quick actions shown spotlight-style ("project › action") when the
// query matches a project name. paths are appended to the project base url.
const PROJECT_ACTIONS = [
    { key: 'new-task', label: 'command:new_task', path: '/tasks?new=1', icon: Plus },
    { key: 'tasks', label: 'command:open_tasks', path: '/tasks', icon: KanbanSquare },
    { key: 'open', label: 'command:open_project', path: '', icon: FolderKanban },
    { key: 'documents', label: 'command:open_documents', path: '/documents', icon: FileText },
] as const;

const PROMPT_TILE_COLOR = '#8b5cf6';

// how each server result group looks, keyed like the response (see SearchController)
const RESULT_META: Record<ResultGroup, { label: string; icon: Icon; color?: string; avatar?: boolean }> = {
    tasks: { label: 'dashboard:tasks', icon: KanbanSquare },
    issues: { label: 'dashboard:issues', icon: MessageSquareWarning },
    documents: { label: 'dashboard:documents', icon: FileText },
    people: { label: 'people:title', icon: Users, avatar: true },
    prompts: { label: 'dashboard:prompts', icon: Sparkles, color: PROMPT_TILE_COLOR },
};

// case and accent insensitive, and every word must appear: "admin usu" finds "Administración › Usuarios"
const normalize = (value: string) => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

const matches = (haystack: string, needle: string) => {
    const text = normalize(haystack);
    return normalize(needle)
        .split(/\s+/)
        .every((word) => text.includes(word));
};

const escapeRegExp = (value: string) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

// wraps every case-insensitive hit of the term in the text with a subtle mark,
// so document snippets show where the match landed (spotlight-style).
function Highlight({ text, term }: { text: string; term: string }) {
    const trimmed = term.trim();
    if (!trimmed) return <>{text}</>;

    const parts = text.split(new RegExp(`(${escapeRegExp(trimmed)})`, 'ig'));

    return (
        <>
            {parts.map((part, index) =>
                part.toLowerCase() === trimmed.toLowerCase() ? (
                    <mark key={index} className="bg-transparent font-semibold text-foreground underline decoration-primary decoration-2 underline-offset-2">
                        {part}
                    </mark>
                ) : (
                    part
                ),
            )}
        </>
    );
}

// spotlight-style leading tile: a rounded colored square with a white glyph,
// or a muted square when no color is given (personal documents).
function Tile({ color, icon: Icon }: { color?: string | null; icon: Icon }) {
    return (
        <span
            className={cn('flex size-8 shrink-0 items-center justify-center rounded-md', !color && 'bg-muted')}
            style={color ? { backgroundColor: color } : undefined}
        >
            <Icon className={color ? 'size-4 text-white' : 'size-4 text-muted-foreground'} />
        </span>
    );
}

export function CommandPalette() {
    const { auth, navProjects } = usePage<SharedData>().props;
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');

    const { results, loading } = useGlobalSearch(query, open);

    // cmd/ctrl+k toggles the palette anywhere; the header button opens it via a
    // custom event so it stays decoupled from this component's state.
    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey)) {
                event.preventDefault();
                setOpen((prev) => !prev);
            }
        };
        const onOpen = () => setOpen(true);
        document.addEventListener('keydown', onKeyDown);
        window.addEventListener('command-palette:open', onOpen);
        return () => {
            document.removeEventListener('keydown', onKeyDown);
            window.removeEventListener('command-palette:open', onOpen);
        };
    }, []);

    useEffect(() => {
        if (!open) setQuery('');
    }, [open]);

    const permissions = auth.user.permissions ?? [];
    const settingsHref = firstAdminTabHref(auth.user);

    const navItems = useMemo(
        () =>
            [
                ...NAV_TARGETS,
                ...(settingsHref ? [{ label: 'admin:title', href: settingsHref, icon: Settings }] : []),
                ...(query === '' ? [] : SECTION_TARGETS),
            ]
                .filter((item: NavTarget) => !item.permission || permissions.includes(item.permission))
                .filter((item: NavTarget) => query === '' || matches(`${item.parent ? t(item.parent) : ''} ${t(item.label)}`, query)),
        [permissions, settingsHref, query],
    );

    const matchedProjects = useMemo(
        () => (query === '' ? [] : navProjects.filter((project) => matches(project.name, query)).slice(0, 4)),
        [navProjects, query],
    );

    const run = (action: () => void) => {
        setOpen(false);
        action();
    };

    const createPersonalDocument = () =>
        router.post('/dashboard/documents', { type: 'rich', title: t('documents:untitled'), content: [] });

    const showQuickCreate = query === '' || matches(t('command:new_document'), query) || matches(t('command:new_prompt'), query);

    return (
        <CommandDialog
            open={open}
            onOpenChange={setOpen}
            shouldFilter={false}
            className="sm:max-w-2xl"
            overlayClassName="bg-black/50"
        >
            <CommandInput
                placeholder={t('command:placeholder')}
                value={query}
                onValueChange={setQuery}
                className="text-base"
                // let the text caret use Home/End (and shift-select) instead of cmdk list navigation
                onKeyDown={(event) => {
                    if (event.key === 'Home' || event.key === 'End') event.stopPropagation();
                }}
            />
            <CommandList className="max-h-[60vh]">
                <CommandEmpty>{loading ? t('command:searching') : t('command:no_results')}</CommandEmpty>

                {showQuickCreate && (
                    <CommandGroup heading={t('command:create')}>
                        <CommandItem value="create-document" onSelect={() => run(createPersonalDocument)}>
                            <FileText className="text-muted-foreground" />
                            {t('command:new_document')}
                        </CommandItem>
                        <CommandItem value="create-prompt" onSelect={() => run(() => router.visit('/dashboard/prompts?new=1'))}>
                            <Sparkles className="text-muted-foreground" />
                            {t('command:new_prompt')}
                        </CommandItem>
                    </CommandGroup>
                )}

                {navItems.length > 0 && (
                    <CommandGroup heading={t('command:navigation')}>
                        {navItems.map((item: NavTarget) => (
                            <CommandItem key={item.href} value={`nav-${item.href}`} onSelect={() => run(() => router.visit(item.href))}>
                                <item.icon className="text-muted-foreground" />
                                {item.parent && (
                                    <>
                                        <span className="text-muted-foreground">{t(item.parent)}</span>
                                        <ChevronRight className="size-3.5 text-muted-foreground" />
                                    </>
                                )}
                                {t(item.label)}
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}

                {matchedProjects.length > 0 && (
                    <CommandGroup heading={t('command:projects')}>
                        {matchedProjects.flatMap((project) =>
                            PROJECT_ACTIONS.map((action) => (
                                <CommandItem
                                    key={`${project.uuid}-${action.key}`}
                                    value={`project-${action.key}-${project.uuid}`}
                                    onSelect={() => run(() => router.visit(`/dashboard/projects/${project.uuid}${action.path}`))}
                                >
                                    <Tile color={project.color} icon={FolderKanban} />
                                    <span className="font-medium">{project.name}</span>
                                    <ChevronRight className="size-3.5 text-muted-foreground" />
                                    <span className="text-muted-foreground">{t(action.label)}</span>
                                    <action.icon className="ml-auto size-4 text-muted-foreground" />
                                </CommandItem>
                            )),
                        )}
                    </CommandGroup>
                )}

                {RESULT_GROUPS.filter((group) => results[group].length > 0).map((group) => {
                    const meta = RESULT_META[group];

                    return (
                        <CommandGroup key={group} heading={t(meta.label)}>
                            {results[group].map((item) => (
                                <CommandItem key={item.id} value={`${group}-${item.id}`} onSelect={() => run(() => router.visit(item.href))}>
                                    {meta.avatar ? (
                                        <UserAvatar user={{ name: item.title, avatar: item.avatar ?? undefined }} className="size-8" />
                                    ) : (
                                        <Tile color={item.color ?? meta.color} icon={item.type === 'file' ? File : meta.icon} />
                                    )}
                                    <div className="flex min-w-0 flex-col">
                                        <span className="truncate font-medium">{item.title}</span>
                                        {item.subtitle && (
                                            <span className="truncate text-xs text-muted-foreground">
                                                <Highlight text={item.subtitle} term={query} />
                                            </span>
                                        )}
                                    </div>
                                    {item.meta && <span className="ml-auto shrink-0 truncate text-xs text-muted-foreground">{item.meta}</span>}
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    );
                })}
            </CommandList>
        </CommandDialog>
    );
}
