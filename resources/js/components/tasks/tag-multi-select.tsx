import { CheckIcon, ChevronDownIcon, X } from 'lucide-react';
import { useState } from 'react';

import { cn, readableInk } from '@/lib/utils';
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
import type { TaskTag } from './types';

interface Props {
    tags: TaskTag[];
    value: number[];
    onChange: (value: number[]) => void;
    disabled?: boolean;
}

export function TagMultiSelect({ tags, value, onChange, disabled = false }: Props) {
    const [open, setOpen] = useState(false);

    const toggle = (id: number) => {
        onChange(value.includes(id) ? value.filter((v) => v !== id) : [...value, id]);
    };

    const selected = tags.filter((tag) => value.includes(tag.id));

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
                        {selected.length === 0 && <span className="text-muted-foreground">{t('tasks:select_tags')}</span>}
                        {selected.map((tag) => (
                            <span
                                key={tag.id}
                                className="inline-flex items-center gap-1 rounded-[3px] px-1.5 py-0.5 text-xs font-medium"
                                style={{ backgroundColor: tag.color, color: readableInk(tag.color) }}
                                onClick={(e) => {
                                    e.stopPropagation();
                                    toggle(tag.id);
                                }}
                            >
                                {tag.name}
                                <X className="size-3" />
                            </span>
                        ))}
                    </span>
                    <ChevronDownIcon className="shrink-0 text-muted-foreground/80" size={16} />
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-full min-w-[var(--radix-popper-anchor-width)] p-0">
                <Command>
                    <CommandInput placeholder={t('tasks:search_tags')} />
                    <CommandList>
                        <CommandEmpty>{t('tags:empty')}</CommandEmpty>
                        <CommandGroup>
                            {tags.map((tag) => (
                                <CommandItem key={tag.id} value={tag.name} onSelect={() => toggle(tag.id)}>
                                    <span className="size-3 rounded-full" style={{ backgroundColor: tag.color }} />
                                    <span className="flex-1">{tag.name}</span>
                                    <CheckIcon
                                        className={cn('ml-2 size-4', value.includes(tag.id) ? 'opacity-100' : 'opacity-0')}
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
