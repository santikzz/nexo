import { TriangleAlert, UserPlus } from 'lucide-react';

import { UserMultiSelect, type AssignableUser } from '@/components/nebula/user-multi-select';
import { Button } from '@/components/ui/button';

export interface VaultPerson {
    id: number;
    name: string;
    is_client: boolean;
    // has set up their own vault, so the key can be sealed to them
    ready: boolean;
}

export interface VaultTeam {
    uuid: string;
    name: string;
    color: string;
    user_ids: number[];
}

interface Props {
    people: VaultPerson[];
    teams: VaultTeam[];
    value: number[];
    onChange: (value: number[]) => void;
    // members when the page opened; removing one of them shows the rotation warning
    initial?: number[];
}

/**
 * Who can open a vault. Clients are labeled and never come in through a team
 * shortcut; people who have not set up their vault are listed but cannot be
 * picked yet, so nobody silently misses out.
 */
export function VaultPeopleField({ people, teams, value, onChange, initial = [] }: Props) {
    const users: AssignableUser[] = people.map((person) => ({
        id: person.id,
        name: person.name,
        unavailable: !person.ready,
        note: !person.ready ? t('vault:not_ready') : person.is_client ? t('vault:client') : null,
    }));

    const addTeam = (team: VaultTeam) => onChange([...new Set([...value, ...team.user_ids])]);
    const missing = (team: VaultTeam) => team.user_ids.some((id) => !value.includes(id));
    const removed = initial.filter((id) => !value.includes(id));

    return (
        <div className="space-y-2">
            <UserMultiSelect
                users={users}
                value={value}
                onChange={onChange}
                placeholder={t('vault:select_members')}
                emptyText={t('vault:no_assignable_users')}
            />

            {teams.some(missing) && (
                <div className="flex flex-wrap gap-2">
                    {teams.filter(missing).map((team) => (
                        <Button key={team.uuid} type="button" variant="outline" size="sm" onClick={() => addTeam(team)}>
                            <UserPlus className="size-4" />
                            <span className="size-2.5 shrink-0 rounded-[2px]" style={{ backgroundColor: team.color }} aria-hidden />
                            {t('vault:add_team', { project: team.name })}
                        </Button>
                    ))}
                </div>
            )}

            {removed.length > 0 && (
                <p className="flex items-start gap-2 rounded-md border border-warning bg-card px-3 py-2.5 text-sm text-warning-ink">
                    <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
                    {t('vault:removed_warning')}
                </p>
            )}
        </div>
    );
}
