import { ProjectAvatar } from '@/components/projects/project-meta';
import { cn, hasPermission } from '@/lib/utils';
import type { NavProject, SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';

interface ProjectTab {
    title: string;
    href: string;
    count?: number;
}

const PROJECT_PATH = /^\/dashboard\/projects\/([^/]+)/;

// the sections of a project the viewer may open, in tab order. the sidebar links
// a project to the first one, so staff land on tasks and clients on issues.
export function projectTabs(project: NavProject, canInvoice: boolean, canUseForms = false): ProjectTab[] {
    const base = `/dashboard/projects/${project.uuid}`;
    const can = (permission: string) => project.permissions?.includes(permission) ?? false;

    return [
        ...(can('tasks.view') ? [{ title: t('dashboard:tasks'), href: `${base}/tasks`, count: project.pendingTasks }] : []),
        ...(can('goals.view') ? [{ title: t('dashboard:goals'), href: `${base}/goals` }] : []),
        ...(can('issues.view') ? [{ title: t('dashboard:issues'), href: `${base}/issues`, count: project.openIssues }] : []),
        ...(can('documents.view') ? [{ title: t('dashboard:documents'), href: `${base}/documents` }] : []),
        ...(can('marketing.view') || can('marketing.approve') ? [{ title: t('dashboard:marketing'), href: `${base}/marketing` }] : []),
        ...(canUseForms ? [{ title: t('dashboard:forms'), href: `${base}/forms` }] : []),
        ...(canInvoice ? [{ title: t('dashboard:invoices'), href: `${base}/invoices` }] : []),
        { title: t('projects:details_tab'), href: base },
    ];
}

// the details tab owns the project root and its edit page; every other tab owns
// its own subtree (a task or issue deep link keeps its tab selected)
function isTabActive(path: string, href: string, base: string): boolean {
    if (href === base) {
        return path === base || path === `${base}/edit`;
    }
    return path === href || path.startsWith(`${href}/`);
}

export function ProjectNav() {
    const { props, url } = usePage<SharedData>();
    const path = url.split('?')[0];
    const uuid = PROJECT_PATH.exec(path)?.[1];
    const project = props.navProjects?.find((item) => item.uuid === uuid);

    if (!project) {
        return null;
    }

    const canInvoice = hasPermission(props.auth.user, 'admin.invoices');
    const canUseForms = hasPermission(props.auth.user, 'forms.use');
    const base = `/dashboard/projects/${project.uuid}`;

    return (
        <div className="border-b border-border bg-background px-4 md:px-6">
            <div className="flex items-center gap-3 pt-4 pb-1.5">
                <ProjectAvatar key={project.uuid} project={project} className="size-9 text-base" />
                <p className="truncate text-xl font-semibold tracking-tight">{project.name}</p>
            </div>
            <nav aria-label={t('projects:sections')} className="flex gap-5 overflow-x-auto">
                {projectTabs(project, canInvoice, canUseForms).map((tab) => {
                    const active = isTabActive(path, tab.href, base);
                    return (
                        <Link
                            key={tab.href}
                            href={tab.href}
                            prefetch
                            aria-current={active ? 'page' : undefined}
                            className={cn(
                                'flex h-10 shrink-0 items-center gap-1.5 rounded-sm text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                active
                                    ? 'font-medium text-foreground shadow-[inset_0_-2px_0_var(--color-primary)]'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tab.title}
                            {!!tab.count && <span className="text-xs tabular-nums text-muted-foreground">{tab.count}</span>}
                        </Link>
                    );
                })}
            </nav>
        </div>
    );
}
