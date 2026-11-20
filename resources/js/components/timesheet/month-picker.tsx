import { format } from 'date-fns';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';

interface Props {
    // selected month as 'YYYY-MM'
    value: string;
    onChange: (month: string) => void;
}

const toDate = (value: string) => {
    const [year, month] = value.split('-').map(Number);
    return new Date(year, (month || 1) - 1, 1);
};

export function MonthPicker({ value, onChange }: Props) {
    
    const selected = toDate(value);
    const [open, setOpen] = useState(false);
    const [year, setYear] = useState(selected.getFullYear());

    const select = (monthIndex: number) => {
        onChange(`${year}-${String(monthIndex + 1).padStart(2, '0')}`);
        setOpen(false);
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button variant="outline" size="sm" className="gap-2">
                    <CalendarDays className="size-4" />
                    {format(selected, 'MMMM yyyy')}
                </Button>
            </PopoverTrigger>
            <PopoverContent className="w-64 p-3" align="end">
                <div className="mb-3 flex items-center justify-between">
                    <Button variant="ghost" size="icon" className="size-7" onClick={() => setYear((y) => y - 1)}>
                        <ChevronLeft className="size-4" />
                    </Button>
                    <span className="text-sm font-medium">{year}</span>
                    <Button variant="ghost" size="icon" className="size-7" onClick={() => setYear((y) => y + 1)}>
                        <ChevronRight className="size-4" />
                    </Button>
                </div>
                <div className="grid grid-cols-3 gap-1.5">
                    {Array.from({ length: 12 }).map((_, i) => {
                        const isSelected = selected.getFullYear() === year && selected.getMonth() === i;
                        return (
                            <Button
                                key={i}
                                variant={isSelected ? 'default' : 'ghost'}
                                size="sm"
                                className={cn('text-xs', !isSelected && 'text-muted-foreground')}
                                onClick={() => select(i)}
                            >
                                {format(new Date(year, i, 1), 'MMM')}
                            </Button>
                        );
                    })}
                </div>
            </PopoverContent>
        </Popover>
    );
}
