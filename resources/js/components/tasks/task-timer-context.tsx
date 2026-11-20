import { router } from '@inertiajs/react';
import axios from 'axios';
import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';

const STORAGE_KEY = 'task-timer';

interface ActiveTimer {
    projectUuid: string;
    taskUuid: string;
    taskTitle: string;
    accumulatedSeconds: number;
    startedAt: number | null;
    running: boolean;
}

interface TimerTarget {
    projectUuid: string;
    taskUuid: string;
    taskTitle: string;
}

interface TaskTimerContextValue {
    timers: ActiveTimer[];
    // first-started timer; drives the header widget and the tab title
    primary: ActiveTimer | null;
    isActive: (taskUuid: string) => boolean;
    isRunning: (taskUuid: string) => boolean;
    elapsedFor: (taskUuid: string) => number;
    start: (target: TimerTarget) => void;
    pause: (taskUuid: string) => void;
    resume: (taskUuid: string) => void;
    stop: (taskUuid: string) => void;
    discard: (taskUuid: string) => void;
}

const TaskTimerContext = createContext<TaskTimerContextValue | null>(null);

function readStorage(): ActiveTimer[] {
    if (typeof window === 'undefined') return [];
    const raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) return [];
    try {
        const parsed = JSON.parse(raw);
        // migrate the old single-timer shape into an array
        if (Array.isArray(parsed)) return parsed as ActiveTimer[];
        return [parsed as ActiveTimer];
    } catch {
        return [];
    }
}

// elapsed is derived from timestamps so it stays exact across refresh / tab close.
// `now` is passed in (not read via Date.now() here) so it is a visible reactive
// input for the compiler; otherwise the once-a-second tick gets memoized away.
function elapsedOf(timer: ActiveTimer | null | undefined, now: number): number {
    if (!timer) return 0;
    const live = timer.running && timer.startedAt ? (now - timer.startedAt) / 1000 : 0;
    return Math.floor(timer.accumulatedSeconds + live);
}

export function TaskTimerProvider({ children }: { children: React.ReactNode }) {
    const [timers, setTimers] = useState<ActiveTimer[]>(() => readStorage());
    // bumped once a second while any timer runs; drives the live hh:mm:ss displays
    const [now, setNow] = useState(() => Date.now());
    const tick = useRef<ReturnType<typeof setInterval> | null>(null);

    const persist = useCallback((next: ActiveTimer[]) => {
        setTimers(next);
        setNow(Date.now());
        if (next.length > 0) {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
        } else {
            localStorage.removeItem(STORAGE_KEY);
        }
    }, []);

    // re-render the hh:mm:ss displays once a second while at least one timer runs
    useEffect(() => {
        if (timers.some((timer) => timer.running)) {
            tick.current = setInterval(() => setNow(Date.now()), 1000);
            return () => {
                if (tick.current) clearInterval(tick.current);
            };
        }
    }, [timers]);

    // show the first-started timer's live count in the tab title; restore on stop
    const primary = timers[0] ?? null;
    const pageTitle = useRef<string | null>(null);
    useEffect(() => {
        if (primary) {
            if (pageTitle.current === null) pageTitle.current = document.title;
            document.title = formatStopwatch(elapsedOf(primary, now));
        } else if (pageTitle.current !== null) {
            document.title = pageTitle.current;
            pageTitle.current = null;
        }
    }, [primary, now]);

    // keep tabs in sync when the timers change in another tab
    useEffect(() => {
        const onStorage = (e: StorageEvent) => {
            if (e.key === STORAGE_KEY) {
                setTimers(readStorage());
                setNow(Date.now());
            }
        };
        window.addEventListener('storage', onStorage);
        return () => window.removeEventListener('storage', onStorage);
    }, []);

    // log the elapsed time as a time entry; discards anything under a minute
    const logEntry = useCallback((current: ActiveTimer) => {
        const minutes = Math.round(elapsedOf(current, Date.now()) / 60);
        if (minutes < 1) return;

        const today = new Date().toISOString().slice(0, 10);
        axios
            .post(`/dashboard/projects/${current.projectUuid}/tasks/${current.taskUuid}/time`, {
                minutes,
                spent_on: today,
                note: null,
            })
            .then(() => router.reload({ only: ['tasks', 'task'] }));
    }, []);

    const start = useCallback(
        (target: TimerTarget) => {
            const existing = timers.find((timer) => timer.taskUuid === target.taskUuid);
            // starting an already-tracked task just resumes it; timers run concurrently
            if (existing) {
                if (existing.running) return;
                persist(
                    timers.map((timer) =>
                        timer.taskUuid === target.taskUuid ? { ...timer, startedAt: Date.now(), running: true } : timer,
                    ),
                );
                return;
            }
            persist([
                ...timers,
                { ...target, accumulatedSeconds: 0, startedAt: Date.now(), running: true },
            ]);
        },
        [timers, persist],
    );

    const pause = useCallback(
        (taskUuid: string) => {
            persist(
                timers.map((timer) =>
                    timer.taskUuid === taskUuid && timer.running
                        ? { ...timer, accumulatedSeconds: elapsedOf(timer, Date.now()), startedAt: null, running: false }
                        : timer,
                ),
            );
        },
        [timers, persist],
    );

    const resume = useCallback(
        (taskUuid: string) => {
            persist(
                timers.map((timer) =>
                    timer.taskUuid === taskUuid && !timer.running
                        ? { ...timer, startedAt: Date.now(), running: true }
                        : timer,
                ),
            );
        },
        [timers, persist],
    );

    const stop = useCallback(
        (taskUuid: string) => {
            const target = timers.find((timer) => timer.taskUuid === taskUuid);
            if (!target) return;
            logEntry(target);
            persist(timers.filter((timer) => timer.taskUuid !== taskUuid));
        },
        [timers, logEntry, persist],
    );

    // clear a timer without logging any time
    const discard = useCallback(
        (taskUuid: string) => {
            persist(timers.filter((timer) => timer.taskUuid !== taskUuid));
        },
        [timers, persist],
    );

    const isActive = useCallback((taskUuid: string) => timers.some((timer) => timer.taskUuid === taskUuid), [timers]);
    const isRunning = useCallback(
        (taskUuid: string) => timers.some((timer) => timer.taskUuid === taskUuid && timer.running),
        [timers],
    );
    const elapsedFor = useCallback(
        (taskUuid: string) => elapsedOf(timers.find((timer) => timer.taskUuid === taskUuid), now),
        [timers, now],
    );

    return (
        <TaskTimerContext.Provider
            value={{ timers, primary, isActive, isRunning, elapsedFor, start, pause, resume, stop, discard }}
        >
            {children}
        </TaskTimerContext.Provider>
    );
}

export function useTaskTimer(): TaskTimerContextValue {
    const ctx = useContext(TaskTimerContext);
    if (!ctx) throw new Error('useTaskTimer must be used within a TaskTimerProvider');
    return ctx;
}

// seconds -> "hh:mm:ss"
export function formatStopwatch(totalSeconds: number): string {
    const s = Math.max(0, Math.floor(totalSeconds));
    const hh = Math.floor(s / 3600);
    const mm = Math.floor((s % 3600) / 60);
    const ss = s % 60;
    const pad = (n: number) => n.toString().padStart(2, '0');
    return `${pad(hh)}:${pad(mm)}:${pad(ss)}`;
}
