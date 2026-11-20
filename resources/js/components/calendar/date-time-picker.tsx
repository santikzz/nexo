import { format, parse } from 'date-fns';
import { CalendarIcon } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';

interface Props {
    // value is a local "yyyy-MM-dd'T'HH:mm" string (datetime-local shape)
    value: string;
    onChange: (value: string) => void;
    // hide the time field for all-day events
    showTime?: boolean;
    disabled?: boolean;
}

function parseValue(value: string): Date {
    const parsed = value ? new Date(value) : new Date();
    return isNaN(parsed.getTime()) ? new Date() : parsed;
}

export function DateTimePicker({ value, onChange, showTime = true, disabled }: Props) {
    const [open, setOpen] = useState(false);
    const current = parseValue(value);

    const emit = (date: Date) => onChange(format(date, "yyyy-MM-dd'T'HH:mm"));

    const handleDate = (day: Date | undefined) => {
        if (!day) return;
        const next = new Date(current);
        next.setFullYear(day.getFullYear(), day.getMonth(), day.getDate());
        emit(next);
        setOpen(false);
    };

    const handleTime = (time: string) => {
        const parsed = parse(time, 'HH:mm', current);
        if (isNaN(parsed.getTime())) return;
        emit(parsed);
    };

    return (
        <div className="flex gap-2">
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={disabled}
                        className={cn('h-9 flex-1 justify-start gap-2 font-normal', !value && 'text-muted-foreground')}
                    >
                        <CalendarIcon className="size-4 text-muted-foreground" />
                        {value ? format(current, 'PP') : t('calendar:pick_date')}
                    </Button>
                </PopoverTrigger>
                <PopoverContent className="w-auto p-0" align="start">
                    <Calendar
                        mode="single"
                        selected={current}
                        defaultMonth={current}
                        onSelect={handleDate}
                        captionLayout="dropdown"
                        initialFocus
                    />
                </PopoverContent>
            </Popover>
            {showTime && (
                <Input
                    type="time"
                    className="h-9 w-28"
                    disabled={disabled}
                    value={format(current, 'HH:mm')}
                    onChange={(e) => handleTime(e.target.value)}
                />
            )}
        </div>
    );
}
