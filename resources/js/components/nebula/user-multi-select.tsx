import { CheckIcon, ChevronDownIcon, X } from 'lucide-react';
import { useState } from 'react';

import { cn } from '@/lib/utils';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';

export interface AssignableUser {
    id: number;
    name: string;
    role?: string | null;
    // short note shown instead of the role (e.g. "Client")
    note?: string | null;
    // listed but not pickable; the note says why
    unavailable?: boolean;
}

interface Props {
    users: AssignableUser[];
    value: number[];
    onChange: (value: number[]) => void;
    disabled?: boolean;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
}

export function UserMultiSelect({
    users,
    value,
    onChange,
    disabled = false,
    placeholder = 'Select users',
    searchPlaceholder = 'Search users...',
    emptyText = 'No users found.',
}: Props) {
    const [open, setOpen] = useState(false);

    const toggle = (id: number) => {
        onChange(value.includes(id) ? value.filter((v) => v !== id) : [...value, id]);
    };

    const selected = users.filter((user) => value.includes(user.id));

    return (
        <Popover onOpenChange={setOpen} open={open}>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    role="combobox"
                    aria-expanded={open}
                    disabled={disabled}
                    className="h-auto min-h-10 w-full justify-between hover:bg-background"
                >
                    <span className="flex flex-wrap gap-1">
                        {selected.length === 0 && <span className="text-muted-foreground">{placeholder}</span>}
                        {selected.map((user) => (
                            <Badge
                                key={user.id}
                                variant="secondary"
                                className="gap-1"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    toggle(user.id);
                                }}
                            >
                                {user.name}
                                <X className="size-3" />
                            </Badge>
                        ))}
                    </span>
                    <ChevronDownIcon className="shrink-0 text-muted-foreground/80" size={16} />
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-full min-w-[var(--radix-popper-anchor-width)] p-0">
                <Command>
                    <CommandInput placeholder={searchPlaceholder} />
                    <CommandList>
                        <CommandEmpty>{emptyText}</CommandEmpty>
                        <CommandGroup>
                            {users.map((user) => (
                                <CommandItem key={user.id} value={user.name} disabled={user.unavailable} onSelect={() => toggle(user.id)}>
                                    <span className="flex flex-1 items-center justify-between gap-3">
                                        <span>{user.name}</span>
                                        {user.note ? (
                                            <span className="text-xs text-muted-foreground">{user.note}</span>
                                        ) : (
                                            user.role && (
                                                <span className="text-xs text-muted-foreground capitalize">
                                                    {t(`roles:${user.role}`)}
                                                </span>
                                            )
                                        )}
                                    </span>
                                    <CheckIcon
                                        className={cn('ml-2 size-4', value.includes(user.id) ? 'opacity-100' : 'opacity-0')}
                                    />
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
