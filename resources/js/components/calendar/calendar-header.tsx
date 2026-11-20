import { format } from 'date-fns';
import { CalendarDays, ChevronDown, ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

import type { CalendarView } from './types';
import { shiftDate, viewRange } from './utils';

const ALL_VIEWS: CalendarView[] = ['month', 'week', 'day', 'agenda'];

interface Props {
    view: CalendarView;
    date: Date;
    onViewChange: (view: CalendarView) => void;
    onDateChange: (date: Date) => void;
    onCreate?: () => void;
    actions?: ReactNode;
    /** subset of views to expose in the toggle group @default all four */
    views?: CalendarView[];
    /** label for the create button @default t('calendar:new_event') */
    createLabel?: string;
}

function rangeLabel(view: CalendarView, date: Date): string {
    if (view === 'month') return format(date, 'MMMM yyyy');
    if (view === 'day') return format(date, 'PPP');

    const { start, end } = viewRange(view, date);
    return `${format(start, 'MMM d')} – ${format(end, 'MMM d, yyyy')}`;
}

export function CalendarHeader({ view, date, onViewChange, onDateChange, onCreate, actions, views = ALL_VIEWS, createLabel }: Props) {
    const [pickerOpen, setPickerOpen] = useState(false);

    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-2">

                <Button variant="outline" size="icon" className="size-8" onClick={() => onDateChange(shiftDate(view, date, -1))}>
                    <ChevronLeft className="size-4" />
                </Button>

                <Button variant="outline" size="icon" className="size-8" onClick={() => onDateChange(shiftDate(view, date, 1))}>
                    <ChevronRight className="size-4" />
                </Button>

                <Button variant="outline" size="sm" onClick={() => onDateChange(new Date())}>
                    {t('calendar:today')}
                </Button>

                <Popover open={pickerOpen} onOpenChange={setPickerOpen}>
                    <PopoverTrigger asChild>
                        <Button variant="outline" size="sm" className="gap-2 px-2 text-lg font-semibold capitalize tracking-tight">
                            <CalendarDays className="size-4 text-muted-foreground" />
                            {rangeLabel(view, date)}
                            <ChevronDown className="size-3 text-muted-foreground" />
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent className="w-auto p-0" align="start">
                        <Calendar
                            mode="single"
                            selected={date}
                            defaultMonth={date}
                            captionLayout="dropdown"
                            onSelect={(day) => {
                                if (!day) return;
                                onDateChange(day);
                                setPickerOpen(false);
                            }}
                        />
                    </PopoverContent>
                </Popover>
            </div>

            <div className="flex flex-wrap items-center gap-2">
                <ToggleGroup
                    type="single"
                    variant="outline"
                    value={view}
                    onValueChange={(value) => value && onViewChange(value as CalendarView)}
                >
                    {views.map((v) => (
                        <ToggleGroupItem key={v} value={v} className="px-3 text-xs">
                            {t(`calendar:${v}`)}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                {actions}
                {onCreate && (
                    <Button onClick={onCreate}>
                        <Plus className="size-4" />
                        {createLabel ?? t('calendar:new_event')}
                    </Button>
                )}
            </div>
        </div>
    );
}
