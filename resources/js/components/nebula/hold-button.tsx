import { useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

interface Props extends React.ComponentProps<typeof Button> {
    onHoldComplete: () => void;
    // how long the user must hold, in ms.
    duration?: number;
    // fill color of the progress overlay.
    progressClassName?: string;
}

// a button that must be pressed and held for `duration` before it fires. a progress
// overlay fills the button while held and resets if released early.
export function HoldButton({
    onHoldComplete,
    duration = 2000,
    progressClassName = 'bg-primary',
    className,
    children,
    ...props
}: Props) {
    const [progress, setProgress] = useState(0);
    const frame = useRef<number | null>(null);
    const start = useRef<number>(0);
    const done = useRef(false);

    const stop = () => {
        if (frame.current !== null) {
            cancelAnimationFrame(frame.current);
            frame.current = null;
        }
    };

    const tick = (now: number) => {
        const elapsed = now - start.current;
        const pct = Math.min(100, (elapsed / duration) * 100);
        setProgress(pct);

        if (pct >= 100) {
            done.current = true;
            stop();
            onHoldComplete();
            return;
        }

        frame.current = requestAnimationFrame(tick);
    };

    const begin = () => {
        if (done.current) return;
        start.current = performance.now();
        frame.current = requestAnimationFrame(tick);
    };

    const reset = () => {
        if (done.current) return;
        stop();
        setProgress(0);
    };

    return (
        <Button
            {...props}
            className={cn('relative overflow-hidden select-none', className)}
            onMouseDown={begin}
            onMouseUp={reset}
            onMouseLeave={reset}
            onTouchStart={begin}
            onTouchEnd={reset}
        >
            <span
                className={cn('absolute inset-y-0 left-0 transition-none', progressClassName)}
                style={{ width: `${progress}%` }}
            />
            <span className="relative z-10 flex items-center gap-2">{children}</span>
        </Button>
    );
}
