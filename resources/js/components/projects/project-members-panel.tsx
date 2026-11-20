import { Link, router } from '@inertiajs/react';
import { SlidersHorizontal, UserMinus, UserPlus } from 'lucide-react';
import { useState } from 'react';

import { PermissionEditor } from '@/components/admin/permission-editor';
import { RoleBadge } from '@/components/admin/role-badge';
import { Panel } from '@/components/nebula/panel';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { UserMultiSelect, type AssignableUser } from '@/components/nebula/user-multi-select';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button, buttonVariants } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

export interface ProjectMember {
    id: number;
    uuid: string;
    name: string;
    avatar?: string | null;
    title?: string | null;
    has_profile: boolean;
    roles: { name: string; color?: string | null }[];
    is_client: boolean;
    // holds admin.projects: every ability everywhere, never overridden or removed
    locked: boolean;
    permissions: string[];
    role_permissions: string[];
    custom_permissions: string[] | null;
}

// an invite not accepted yet has no profile to open
export function MemberName({ member }: { member: { uuid: string; name: string; has_profile: boolean } }) {
    if (!member.has_profile) {
        return <span className="truncate text-sm font-medium">{member.name}</span>;
    }

    return (
        <Link href={`/dashboard/people/${member.uuid}`} className="truncate text-sm font-medium hover:underline">
            {member.name}
        </Link>
    );
}

interface Props {
    projectUuid: string;
    members: ProjectMember[];
    assignableUsers: AssignableUser[];
    catalog: string[];
}

/**
 * Who is in the project and what each one may do there: add people, open a
 * member's permission override, or take them out. Admins are listed but locked.
 */
export function ProjectMembersPanel({ projectUuid, members, assignableUsers, catalog }: Props) {
    const base = `/dashboard/projects/${projectUuid}/members`;
    const [adding, setAdding] = useState<number[]>([]);
    const [busy, setBusy] = useState(false);
    const [editing, setEditing] = useState<ProjectMember | null>(null);
    const [draft, setDraft] = useState<string[] | null>(null);
    const [removing, setRemoving] = useState<ProjectMember | null>(null);

    const memberIds = new Set(members.map((member) => member.id));
    const candidates = assignableUsers.filter((user) => !memberIds.has(user.id));

    // team first, then clients, then the locked admins at the bottom
    const sorted = [...members].sort(
        (a, b) => Number(a.locked) - Number(b.locked) || Number(a.is_client) - Number(b.is_client) || a.name.localeCompare(b.name),
    );

    const add = () => {
        if (adding.length === 0) return;
        router.post(base, { user_ids: adding }, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onSuccess: () => setAdding([]),
            onFinish: () => setBusy(false),
        });
    };

    const remove = () => {
        if (!removing) return;
        router.delete(`${base}/${removing.uuid}`, {
            preserveScroll: true,
            onFinish: () => setRemoving(null),
        });
    };

    const openPermissions = (member: ProjectMember) => {
        setEditing(member);
        setDraft(member.custom_permissions);
    };

    const savePermissions = () => {
        if (!editing) return;
        router.put(`${base}/${editing.uuid}/permissions`, { permissions: draft }, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onSuccess: () => setEditing(null),
            onFinish: () => setBusy(false),
        });
    };

    return (
        <Panel
            title={t('projects:members')}
            actions={<span className="text-xs font-medium text-muted-foreground tabular-nums">{members.length}</span>}
            flush
        >
            <div className="flex flex-col gap-2 border-b p-4 sm:flex-row sm:items-start">
                <div className="min-w-0 flex-1">
                    <UserMultiSelect
                        users={candidates}
                        value={adding}
                        onChange={setAdding}
                        disabled={busy || candidates.length === 0}
                        placeholder={candidates.length === 0 ? t('projects:everyone_added') : t('projects:select_members')}
                        searchPlaceholder={t('common:search_placeholder')}
                        emptyText={t('projects:no_people_found')}
                    />
                </div>
                <Button onClick={add} disabled={busy || adding.length === 0} className="h-10 shrink-0">
                    <UserPlus className="size-4" />
                    {t('projects:add_members')}
                </Button>
            </div>

            {sorted.length === 0 ? (
                <p className="p-4 text-sm text-muted-foreground">{t('projects:no_members')}</p>
            ) : (
                <ul className="divide-y">
                    {sorted.map((member) => (
                        <li key={member.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-2.5">
                            <UserAvatar user={{ name: member.name, avatar: member.avatar ?? undefined }} className="size-8" />
                            <div className="flex min-w-40 flex-1 flex-col">
                                <MemberName member={member} />
                                <span className="truncate text-xs text-muted-foreground tabular-nums">
                                    {member.title && `${member.title} · `}
                                    {member.locked
                                        ? t('projects:full_access')
                                        : member.custom_permissions !== null
                                          ? t('projects:custom_access', { count: member.permissions.length, total: catalog.length })
                                          : t('permissions:granted_count', { count: member.permissions.length, total: catalog.length })}
                                </span>
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {member.roles.map((role) => (
                                    <RoleBadge key={role.name} name={role.name} color={role.color} />
                                ))}
                            </div>
                            {!member.locked && (
                                <div className="flex gap-1">
                                    <Button variant="outline" size="sm" onClick={() => openPermissions(member)}>
                                        <SlidersHorizontal className="size-4" />
                                        {t('projects:permissions')}
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-7 text-muted-foreground hover:text-destructive"
                                        onClick={() => setRemoving(member)}
                                        aria-label={t('projects:remove_member', { name: member.name })}
                                    >
                                        <UserMinus className="size-4" />
                                    </Button>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            <Dialog open={editing !== null} onOpenChange={(isOpen) => !isOpen && setEditing(null)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editing?.name}</DialogTitle>
                        <DialogDescription>{t('permissions:project_dialog_description')}</DialogDescription>
                    </DialogHeader>
                    {editing && (
                        <PermissionEditor catalog={catalog} defaults={editing.role_permissions} value={draft} onChange={setDraft} disabled={busy} />
                    )}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setEditing(null)} disabled={busy}>
                            {t('common:cancel')}
                        </Button>
                        <Button onClick={savePermissions} disabled={busy}>
                            {t('common:save')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <AlertDialog open={removing !== null} onOpenChange={(isOpen) => !isOpen && setRemoving(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{t('projects:remove_member_title', { name: removing?.name })}</AlertDialogTitle>
                        <AlertDialogDescription>{t('projects:remove_member_description')}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>{t('common:cancel')}</AlertDialogCancel>
                        <AlertDialogAction onClick={remove} className={buttonVariants({ variant: 'destructive' })}>
                            {t('projects:remove')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </Panel>
    );
}
