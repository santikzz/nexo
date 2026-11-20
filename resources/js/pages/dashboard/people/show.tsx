import { Link } from '@inertiajs/react';
import { Clock, ExternalLink, Link2, Pencil, ShieldCheck } from 'lucide-react';
import { format, formatDistanceToNowStrict } from 'date-fns';

import { AdminLayout } from '@/components/admin/admin-layout';
import { RoleBadge } from '@/components/admin/role-badge';
import { DetailRow, Panel } from '@/components/nebula/panel';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/money';
import type { BreadcrumbItem } from '@/types';

interface PersonRole {
    name: string;
    color: string | null;
}

interface ProjectRef {
    uuid: string;
    name: string;
    color: string;
}

interface Person {
    uuid: string;
    name: string;
    avatar: string | null;
    title: string | null;
    pronouns: string | null;
    bio: string | null;
    timezone: string | null;
    links: string[];
    banner_color: string | null;
    banner: string | null;
    is_client: boolean;
    roles: PersonRole[];
    member_since: string;
    shared_projects: ProjectRef[];
    // private: only for the person themselves or whoever manages that area
    email: string | null;
    projects: ProjectRef[] | null;
    last_active_at: string | null;
    hours: { month: string; worked: number; estimated: number } | null;
    billing: { rate: number | null; currency: string | null; amount: number | null } | null;
}

interface Props {
    person: Person;
    can: { edit_profile: boolean; manage: boolean; see_hours_detail: boolean };
}

// the person's current time and zone; null for an unknown zone
function localTime(timezone: string | null): { time: string; zone: string } | null {
    if (!timezone) return null;
    try {
        const time = new Intl.DateTimeFormat(undefined, { hour: '2-digit', minute: '2-digit', timeZone: timezone }).format(new Date());
        return { time, zone: timezone.replaceAll('_', ' ') };
    } catch {
        return null;
    }
}

const hostOf = (url: string) => {
    try {
        return new URL(url).host.replace(/^www\./, '');
    } catch {
        return url;
    }
};

function ProjectList({ projects, empty }: { projects: ProjectRef[]; empty: string }) {
    if (projects.length === 0) return <p className="text-sm text-muted-foreground">{empty}</p>;

    return (
        <ul className="space-y-1.5">
            {projects.map((project) => (
                <li key={project.uuid}>
                    <Link href={`/dashboard/projects/${project.uuid}`} className="flex items-center gap-2 rounded-md px-1 py-0.5 text-sm hover:bg-accent">
                        <span className="size-3 shrink-0 rounded-sm" style={{ backgroundColor: project.color }} aria-hidden />
                        <span className="truncate">{project.name}</span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

export default function PersonProfile({ person, can }: Props) {
    const time = localTime(person.timezone);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: person.name, href: `/dashboard/people/${person.uuid}` },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={person.name}>
            <div className="mx-auto w-full max-w-5xl space-y-4">
                <header className="overflow-hidden rounded-md border bg-card">
                    <div
                        className="aspect-3/1 max-h-48 w-full bg-muted"
                        style={person.banner_color ? { backgroundColor: person.banner_color } : undefined}
                        aria-hidden
                    >
                        {person.banner && <img src={person.banner} alt="" className="size-full object-cover" />}
                    </div>
                    <div className="flex flex-wrap items-end gap-4 px-5 pb-4">
                        <UserAvatar user={{ name: person.name, avatar: person.avatar ?? undefined }} className="-mt-10 size-20 text-xl ring-4 ring-card" />
                        <div className="min-w-0 flex-1 pt-3">
                            <h1 className="flex flex-wrap items-baseline gap-x-2 text-xl font-semibold tracking-tight">
                                {person.name}
                                {person.pronouns && <span className="text-sm font-normal text-muted-foreground">{person.pronouns}</span>}
                            </h1>
                            {person.title && <p className="text-sm text-muted-foreground">{person.title}</p>}
                            {person.roles.length > 0 && (
                                <div className="mt-2 flex flex-wrap gap-1">
                                    {person.roles.map((role) => (
                                        <RoleBadge key={role.name} name={role.name} color={role.color} />
                                    ))}
                                </div>
                            )}
                        </div>
                        <div className="flex gap-2 pt-3">
                            {can.edit_profile && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href="/settings/profile">
                                        <Pencil className="size-4" />
                                        {t('people:edit_profile')}
                                    </Link>
                                </Button>
                            )}
                            {can.manage && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={`/dashboard/users/${person.uuid}/edit`}>
                                        <ShieldCheck className="size-4" />
                                        {t('people:manage')}
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                </header>

                {person.hours && (
                    <section aria-label={t('people:this_month')} className="grid grid-cols-2 gap-px overflow-hidden rounded-md border bg-border md:grid-cols-4">
                        <Stat label={t('people:worked')} value={`${person.hours.worked}h`} />
                        <Stat label={t('people:estimated')} value={`${person.hours.estimated}h`} />
                        {person.billing && (
                            <>
                                <Stat
                                    label={t('people:rate')}
                                    value={person.billing.rate !== null ? formatMoney(person.billing.rate, person.billing.currency ?? 'USD') : '-'}
                                />
                                <Stat
                                    label={t('people:billable')}
                                    value={person.billing.amount !== null ? formatMoney(person.billing.amount, person.billing.currency ?? 'USD') : '-'}
                                />
                            </>
                        )}
                    </section>
                )}

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <div className="space-y-4">
                        <Panel title={t('people:about')}>
                            {person.bio ? (
                                <p className="max-w-prose text-sm whitespace-pre-line">{person.bio}</p>
                            ) : (
                                <p className="text-sm text-muted-foreground">{can.edit_profile ? t('people:no_bio_self') : t('people:no_bio')}</p>
                            )}
                            {person.links.length > 0 && (
                                <ul className="mt-4 flex flex-wrap gap-x-4 gap-y-2">
                                    {person.links.map((link) => (
                                        <li key={link}>
                                            <a href={link} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex items-center gap-1.5 text-sm text-info hover:underline">
                                                <Link2 className="size-4" aria-hidden />
                                                {hostOf(link)}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>

                        {person.projects ? (
                            <Panel title={t('people:projects')}>
                                <ProjectList projects={person.projects} empty={t('people:no_projects')} />
                            </Panel>
                        ) : (
                            <Panel title={t('people:shared_projects')}>
                                <ProjectList projects={person.shared_projects} empty={t('people:no_shared_projects')} />
                            </Panel>
                        )}
                    </div>

                    <div className="space-y-4">
                        <Panel title={t('people:details')}>
                            <dl>
                                {time && (
                                    <DetailRow label={t('people:local_time')}>
                                        <span className="flex items-center gap-1.5 tabular-nums">
                                            <Clock className="size-3.5 shrink-0 text-muted-foreground" aria-hidden />
                                            {time.time}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">{time.zone}</span>
                                    </DetailRow>
                                )}
                                <DetailRow label={t('people:member_since')}>{format(new Date(person.member_since), 'PP')}</DetailRow>
                                {person.last_active_at && (
                                    <DetailRow label={t('users:last_active')}>
                                        {formatDistanceToNowStrict(new Date(person.last_active_at), { addSuffix: true })}
                                    </DetailRow>
                                )}
                                {person.is_client && <DetailRow label={t('people:type')}>{t('people:client')}</DetailRow>}
                                {person.email && (
                                    <DetailRow label={t('common:email')}>
                                        <a href={`mailto:${person.email}`} className="text-info hover:underline">
                                            {person.email}
                                        </a>
                                    </DetailRow>
                                )}
                            </dl>
                        </Panel>

                        {can.see_hours_detail && person.hours && (
                            <Button variant="outline" size="sm" asChild className="w-full">
                                <Link href={can.edit_profile ? '/dashboard/timesheet' : '/dashboard/admin/timesheets'}>
                                    <ExternalLink className="size-4" />
                                    {t('people:hours_detail')}
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="bg-card px-4 py-3">
            <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{label}</p>
            <p className="text-2xl font-semibold tracking-tight tabular-nums">{value}</p>
        </div>
    );
}
