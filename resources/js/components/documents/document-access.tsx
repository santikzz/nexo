import { router, usePage } from '@inertiajs/react';
import { Eye, Lock, Users } from 'lucide-react';
import { useState, type ComponentType } from 'react';

import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { SharedData } from '@/types';
import type { DocumentAccess, DocumentPermission, DocumentResource, ProjectClient } from './types';

// one plain word per access level, used by every sharing control
export const ACCESS_LEVELS: DocumentPermission[] = ['write', 'read', 'none'];
export const accessLabel = (level: DocumentPermission) => t(`documents:access_${level}`);

export const isClientVisible = (access: DocumentAccess) => access.client !== 'none';

/**
 * Lock "Team only" or eye "Client can see" label for a project document, so the
 * boundary with the client is readable at a glance (never by color alone).
 * Only the team sees it: a client only ever sees what is theirs. `compact`
 * drops the team-only state, for dense lists where only the exception counts.
 */
export function DocumentVisibilityLabel({ document, compact = false, className }: { document: DocumentResource; compact?: boolean; className?: string }) {
    const { auth } = usePage<SharedData>().props;
    const visible = isClientVisible(document.access);

    if (document.is_personal || auth.user?.is_client || (compact && !visible)) {
        return null;
    }

    const Icon = visible ? Eye : Lock;

    return (
        <span
            className={cn(
                'inline-flex h-5 shrink-0 items-center gap-1 rounded-[3px] px-1.5 text-xs font-medium whitespace-nowrap',
                visible ? 'bg-card text-warning-ink ring-1 ring-warning ring-inset' : 'bg-muted text-muted-foreground',
                className,
            )}
        >
            <Icon className="size-3" aria-hidden />
            {visible ? t('documents:client_can_see') : t('documents:team_only')}
        </span>
    );
}

interface GeneralAccessProps {
    document: DocumentResource;
    clients: ProjectClient[];
}

/**
 * General access of a project document in two rows: what the project team gets
 * and what the client gets. Each change saves at once and rolls back on error.
 */
export function DocumentGeneralAccess({ document, clients }: GeneralAccessProps) {
    const [access, setAccess] = useState<DocumentAccess>(document.access);
    const projectName = document.project?.name ?? '';

    const change = (next: DocumentAccess) => {
        const previous = access;
        setAccess(next);
        router.post(`/dashboard/documents/${document.uuid}/access`, { ...next }, {
            preserveScroll: true,
            preserveState: true,
            onError: () => setAccess(previous),
        });
    };

    const clientNames = clients.map((client) => client.name).join(', ');

    return (
        <div className="space-y-2">
            <div className="divide-y rounded-md border">
                <AccessRow
                    icon={Users}
                    label={t('documents:access_team')}
                    hint={t('documents:access_team_hint', { project: projectName })}
                    value={access.team}
                    onChange={(team) => change({ ...access, team })}
                />
                <AccessRow
                    icon={Eye}
                    label={t('documents:access_client')}
                    hint={clientNames || t('documents:access_client_none')}
                    value={access.client}
                    onChange={(client) => change({ ...access, client })}
                />
            </div>
            <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                {isClientVisible(access) ? <Eye className="size-3.5 text-warning-ink" aria-hidden /> : <Lock className="size-3.5" aria-hidden />}
                {isClientVisible(access) ? t('documents:client_can_see_long') : t('documents:team_only_long')}
            </p>
        </div>
    );
}

interface AccessRowProps {
    icon: ComponentType<{ className?: string }>;
    label: string;
    hint: string;
    value: DocumentPermission;
    onChange: (value: DocumentPermission) => void;
}

function AccessRow({ icon: Icon, label, hint, value, onChange }: AccessRowProps) {
    return (
        <div className="flex items-center gap-3 px-3 py-2.5">
            <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-muted">
                <Icon className="size-4 text-muted-foreground" />
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-sm font-medium">{label}</p>
                <p className="truncate text-xs text-muted-foreground" title={hint}>
                    {hint}
                </p>
            </div>
            <Select value={value} onValueChange={(next) => onChange(next as DocumentPermission)}>
                <SelectTrigger className="w-32 shrink-0" aria-label={label}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent align="end">
                    {ACCESS_LEVELS.map((level) => (
                        <SelectItem key={level} value={level}>
                            {accessLabel(level)}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
