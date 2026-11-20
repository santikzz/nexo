import { Check } from 'lucide-react';

import { cn, readableInk } from '@/lib/utils';

// solid, saturated swatches from the system palette (no pastels)
export const SWATCHES = ['#2385c2', '#0c66e4', '#6e5dc6', '#8e5fa0', '#1f845a', '#2a9d7f', '#b38600', '#e56910', '#c9372c', '#44546f'];

interface Props {
    value: string | null;
    onChange: (color: string | null) => void;
    label: string;
}

// one-click color choice, plus "none"
export function ColorSwatches({ value, onChange, label }: Props) {
    return (
        <div className="flex flex-wrap items-center gap-2" role="radiogroup" aria-label={label}>
            <button
                type="button"
                role="radio"
                aria-checked={value === null}
                onClick={() => onChange(null)}
                className={cn('h-7 rounded-md border px-2 text-xs text-muted-foreground hover:bg-accent', value === null && 'ring-2 ring-ring ring-offset-1')}
            >
                {t('common:none', { defaultValue: '-' })}
            </button>
            {SWATCHES.map((color) => (
                <button
                    key={color}
                    type="button"
                    role="radio"
                    aria-checked={value === color}
                    aria-label={color}
                    onClick={() => onChange(color)}
                    className={cn('flex size-7 items-center justify-center rounded-md', value === color && 'ring-2 ring-ring ring-offset-1')}
                    style={{ backgroundColor: color }}
                >
                    {value === color && <Check className="size-4" style={{ color: readableInk(color) }} />}
                </button>
            ))}
        </div>
    );
}
