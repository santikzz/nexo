import { UserAvatar } from '@/components/nebula/user-avatar';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';

export interface VaultMember {
    id: number;
    name: string;
    role: string;
    avatar?: string | null;
}

interface Props {
    members: VaultMember[];
    max?: number;
}

// an overlapping avatar stack with a tooltip per member (owner is labelled). a
// trailing "+N" chip collapses any overflow. used in the vault header.
export function VaultMembers({ members, max = 5 }: Props) {
    const shown = members.slice(0, max);
    const overflow = members.length - shown.length;

    return (
        <div className="flex items-center gap-2">
            <div className="flex -space-x-2">
                {shown.map((member) => (
                    <Tooltip key={member.id}>
                        <TooltipTrigger asChild>
                            <span className="inline-block rounded-full ring-2 ring-background">
                                <UserAvatar
                                    user={{ name: member.name, avatar: member.avatar ?? undefined }}
                                    className="size-7"
                                />
                            </span>
                        </TooltipTrigger>
                        <TooltipContent>
                            {member.name}
                            {member.role === 'owner' && ` - ${t('vault:owner')}`}
                        </TooltipContent>
                    </Tooltip>
                ))}

                {overflow > 0 && (
                    <span className="inline-flex size-7 items-center justify-center rounded-full bg-muted text-xs font-medium text-muted-foreground ring-2 ring-background">
                        +{overflow}
                    </span>
                )}
            </div>

            <span className="text-sm text-muted-foreground">
                {members.length === 1 ? t('vault:only_you') : t('vault:members_count', { count: members.length })}
            </span>
        </div>
    );
}
