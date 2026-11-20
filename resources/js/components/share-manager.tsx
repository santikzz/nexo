import { router } from '@inertiajs/react';
import { Check, ChevronsUpDown, Trash2, UserPlus } from 'lucide-react';
import { useMemo, useState } from 'react';

import { accessLabel } from '@/components/documents/document-access';
import type { DocumentPermission } from '@/components/documents/types';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { Button } from '@/components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';

export interface ShareEntry {
    id: number;
    name: string;
    avatar?: string | null;
    permission: DocumentPermission;
}

export interface SharePerson {
    id: number;
    name: string;
    is_client?: boolean;
}

interface Props {
    // collection url: POST adds or changes a person, DELETE {baseUrl}/{id} removes them
    baseUrl: string;
    entries: ShareEntry[];
    people: SharePerson[];
    // project documents also allow "no access" for one person
    allowNone?: boolean;
}

/**
 * Per-person access to one shared item (document, folder or prompt): pick a person
 * and a level, change a level in place, or remove someone. Removing takes effect
 * at once.
 */
export function ShareManager({ baseUrl, entries, people, allowNone = false }: Props) {
    const [open, setOpen] = useState(false);
    const [userId, setUserId] = useState<number | null>(null);
    const [permission, setPermission] = useState<DocumentPermission>('read');

    const levels: DocumentPermission[] = allowNone ? ['read', 'write', 'none'] : ['read', 'write'];
    const sharedIds = useMemo(() => new Set(entries.map((entry) => entry.id)), [entries]);
    const available = people.filter((person) => !sharedIds.has(person.id));
    const selected = people.find((person) => person.id === userId) ?? null;

    const save = (id: number, level: DocumentPermission, onSuccess?: () => void) =>
        router.post(baseUrl, { user_id: id, permission: level }, { preserveScroll: true, onSuccess });

    const add = () => {
        if (!userId) return;
        save(userId, permission, () => {
            setUserId(null);
            setPermission('read');
        });
    };

    const remove = (id: number) => router.delete(`${baseUrl}/${id}`, { preserveScroll: true });

    const levelSelect = (value: DocumentPermission, onChange: (level: DocumentPermission) => void, label: string) => (
        <Select value={value} onValueChange={(level) => onChange(level as DocumentPermission)}>
            <SelectTrigger className="w-32 shrink-0" aria-label={label}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {levels.map((level) => (
                    <SelectItem key={level} value={level}>
                        {accessLabel(level)}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <div className="space-y-3">
            <div className="flex items-center gap-2">
                <Popover open={open} onOpenChange={setOpen}>
                    <PopoverTrigger asChild>
                        <Button variant="outline" role="combobox" className="min-w-0 flex-1 justify-between font-normal">
                            <span className={cn('truncate', !selected && 'text-muted-foreground')}>{selected ? selected.name : t('documents:invite_placeholder')}</span>
                            <ChevronsUpDown className="size-4 shrink-0 text-muted-foreground" />
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent align="start" className="w-[var(--radix-popper-anchor-width)] p-0">
                        <Command>
                            <CommandInput placeholder={t('documents:invite_search')} />
                            <CommandList>
                                <CommandEmpty>{t('documents:invite_empty')}</CommandEmpty>
                                <CommandGroup>
                                    {available.map((person) => (
                                        <CommandItem
                                            key={person.id}
                                            value={person.name}
                                            onSelect={() => {
                                                setUserId(person.id);
                                                setOpen(false);
                                            }}
                                        >
                                            <span className="flex-1">{person.name}</span>
                                            {person.is_client && <span className="text-xs text-muted-foreground">{t('documents:access_client')}</span>}
                                            <Check className={cn('size-4', userId === person.id ? 'opacity-100' : 'opacity-0')} />
                                        </CommandItem>
                                    ))}
                                </CommandGroup>
                            </CommandList>
                        </Command>
                    </PopoverContent>
                </Popover>

                {levelSelect(permission, setPermission, t('documents:people_with_access'))}

                <Button onClick={add} disabled={!userId}>
                    <UserPlus className="size-4" />
                    {t('documents:invite')}
                </Button>
            </div>

            {entries.length > 0 && (
                <ul className="divide-y rounded-md border">
                    {entries.map((entry) => (
                        <li key={entry.id} className="flex items-center gap-2 px-2 py-1.5">
                            <UserAvatar user={{ name: entry.name, avatar: entry.avatar ?? undefined }} className="size-6 text-[10px]" />
                            <span className="min-w-0 flex-1 truncate text-sm">{entry.name}</span>
                            {levelSelect(entry.permission, (level) => save(entry.id, level), entry.name)}
                            <Button
                                variant="ghost"
                                size="sm"
                                className="text-destructive"
                                onClick={() => remove(entry.id)}
                                aria-label={t('documents:remove_access', { name: entry.name })}
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
