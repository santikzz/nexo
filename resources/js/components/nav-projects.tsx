import { useEffect, useMemo, useState } from 'react';
import { NavBadge } from '@/components/nav-badge';
import { projectTabs } from '@/components/project-nav';
import { SidebarGroup, SidebarGroupAction, SidebarGroupLabel, SidebarMenu, SidebarMenuAction, SidebarMenuButton, SidebarMenuItem, } from '@/components/ui/sidebar';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import { hasPermission } from '@/lib/utils';
import type { NavProject, SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors, type DragEndEvent, } from '@dnd-kit/core';
import { SortableContext, arrayMove, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Archive, ArchiveRestore, Plus, GripVerticalIcon, MoreHorizontal, Settings2 } from 'lucide-react';

const SHOW_ARCHIVED_KEY = 'sidebar:show-archived';

export function NavProjects() {

    const { props, url } = usePage<SharedData>();
    const canInvoice = hasPermission(props.auth.user, 'admin.invoices');
    const canManageProjects = hasPermission(props.auth.user, 'admin.projects');

    const [items, setItems] = useState<NavProject[]>(props.navProjects ?? []);
    const [showArchived, setShowArchived] = useState<boolean>(
        () => typeof window !== 'undefined' && window.localStorage.getItem(SHOW_ARCHIVED_KEY) === 'true',
    );

    // keep local order in sync when the shared prop changes (navigation, create/delete)
    useEffect(() => {
        setItems(props.navProjects ?? []);
    }, [props.navProjects]);

    useEffect(() => {
        window.localStorage.setItem(SHOW_ARCHIVED_KEY, String(showArchived));
    }, [showArchived]);

    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );

    const visibleItems = useMemo(
        () => (showArchived ? items : items.filter((p) => !p.archived)),
        [items, showArchived],
    );

    // nothing to manage and no toggle worth showing
    if (items.length === 0) {
        return null;
    }

    const handleDragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) return;

        const oldIndex = visibleItems.findIndex((p) => p.uuid === active.id);
        const newIndex = visibleItems.findIndex((p) => p.uuid === over.id);
        if (oldIndex < 0 || newIndex < 0) return;

        const orderedVisible = arrayMove(visibleItems, oldIndex, newIndex);

        // splice the reordered visible projects back into the full list, leaving
        // archived (hidden) projects untouched in their slots.
        const queue = [...orderedVisible];
        const merged = items.map((p) => (p.archived && !showArchived ? p : queue.shift()!));
        setItems(merged);

        router.post(
            '/dashboard/projects/reorder',
            { project_uuids: orderedVisible.map((p) => p.uuid) },
            { preserveScroll: true, preserveState: true },
        );
    };

    const toggleArchive = (project: NavProject) => {
        const archived = !project.archived;
        setItems((prev) => prev.map((p) => (p.uuid === project.uuid ? { ...p, archived } : p)));
        router.post(
            `/dashboard/projects/${project.uuid}/archive`,
            { archived },
            { preserveScroll: true, preserveState: true },
        );
    };

    const path = url.split('?')[0];

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{t('dashboard:projects')}</SidebarGroupLabel>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <SidebarGroupAction title={t('projects:options')} className="top-1.5 text-muted-foreground hover:text-sidebar-foreground">
                        <Settings2 />
                    </SidebarGroupAction>
                </DropdownMenuTrigger>
                <DropdownMenuContent side="right" align="start">
                    <DropdownMenuItem
                        onSelect={(e) => e.preventDefault()}
                        onClick={() => setShowArchived((v) => !v)}
                        className="justify-between gap-4"
                    >
                        <span>{t('projects:show_archived')}</span>
                        <Switch checked={showArchived} className="pointer-events-none" />
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <SidebarMenu>
                <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={handleDragEnd}>
                    <SortableContext items={visibleItems.map((p) => p.uuid)} strategy={verticalListSortingStrategy}>
                        {visibleItems.map((project) => {
                            const base = `/dashboard/projects/${project.uuid}`;
                            return (
                                <SortableProjectItem
                                    key={project.uuid}
                                    project={project}
                                    href={projectTabs(project, canInvoice)[0].href}
                                    active={path === base || path.startsWith(`${base}/`)}
                                    onToggleArchive={toggleArchive}
                                />
                            );
                        })}
                    </SortableContext>
                </DndContext>

                {canManageProjects && (
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild tooltip={t('projects:create')} className="text-muted-foreground hover:text-foreground">
                            <Link href="/dashboard/projects/create" prefetch>
                                <Plus />
                                <span>{t('projects:create')}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                )}
            </SidebarMenu>
        </SidebarGroup>
    );
}

interface SortableProjectItemProps {
    project: NavProject;
    href: string;
    active: boolean;
    onToggleArchive: (project: NavProject) => void;
}

function SortableProjectItem({ project, href, active, onToggleArchive }: SortableProjectItemProps) {
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id: project.uuid });

    const style = {
        transform: CSS.Transform.toString(transform),
        transition,
        opacity: isDragging ? 0.5 : project.archived ? 0.6 : undefined,
    };

    // the drag handle sits on top of the color square and only shows on hover or
    // keyboard focus. dragging the link itself would navigate on drop.
    return (
        <SidebarMenuItem ref={setNodeRef} style={style}>
            <SidebarMenuButton asChild isActive={active} tooltip={project.name}>
                <Link href={href} prefetch>
                    <span
                        className="size-3 shrink-0 rounded-sm group-hover/menu-item:invisible group-data-[collapsible=icon]:visible!"
                        style={{ backgroundColor: project.color }}
                    />
                    <span className="truncate">{project.name}</span>
                    <NavBadge count={project.openIssues} />
                </Link>
            </SidebarMenuButton>
            <button
                type="button"
                {...attributes}
                {...listeners}
                aria-label={t('projects:reorder')}
                title={t('projects:reorder')}
                className="absolute top-1.5 left-1 flex size-5 cursor-grab items-center justify-center rounded-sm text-muted-foreground opacity-0 outline-hidden group-hover/menu-item:opacity-100 hover:text-sidebar-foreground focus-visible:bg-sidebar-accent focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-sidebar-ring active:cursor-grabbing group-data-[collapsible=icon]:hidden"
            >
                <GripVerticalIcon className="size-3.5" />
            </button>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <SidebarMenuAction showOnHover title={t('projects:options')}>
                        <MoreHorizontal />
                    </SidebarMenuAction>
                </DropdownMenuTrigger>
                <DropdownMenuContent side="right" align="start">
                    <DropdownMenuItem onClick={() => onToggleArchive(project)}>
                        {project.archived ? <ArchiveRestore /> : <Archive />}
                        <span>{project.archived ? t('projects:unarchive') : t('projects:archive')}</span>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    );
}
