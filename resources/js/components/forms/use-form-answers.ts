import axios from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';

import type { Answer, Answers, FileAnswer } from './types';

export type SaveState = 'idle' | 'saving' | 'saved' | 'error';

const SAVE_DELAY = 1000;
const RETRY_DELAY = 5000;

// no connection or a server hiccup; a closed or deleted form is not worth another try
const canRetry = (error: unknown) => axios.isAxiosError(error) && (!error.response || error.response.status >= 429);

/**
 * The answers of a public form, saved a second after the last change and when the
 * page is hidden. Requests go one after another, so an old draft never lands on
 * top of a newer one.
 */
export function useFormAnswers(token: string, initial: Answers) {
    const [answers, setAnswers] = useState<Answers>(initial);
    const [saveState, setSaveState] = useState<SaveState>('idle');
    const latest = useRef(initial);
    const timer = useRef<number | undefined>(undefined);
    const queue = useRef<Promise<void>>(Promise.resolve());

    // resolves once everything written so far was sent
    const flush = useCallback((): Promise<void> => {
        if (timer.current !== undefined) {
            window.clearTimeout(timer.current);
            timer.current = undefined;
            setSaveState('saving');
            queue.current = queue.current.then(async () => {
                try {
                    await axios.put(`/f/${token}`, { answers: latest.current });
                    setSaveState('saved');
                } catch (error) {
                    setSaveState('error');
                    if (canRetry(error)) timer.current ??= window.setTimeout(() => void flush(), RETRY_DELAY);
                }
            });
        }
        return queue.current;
    }, [token]);

    const apply = (next: Answers) => {
        latest.current = next;
        setAnswers(next);
    };

    const change = (id: string, value: Answer | undefined) => {
        apply({ ...latest.current, [id]: value });
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(flush, SAVE_DELAY);
    };

    // uploads are already stored by the server: nothing to save
    const changeFiles = (id: string, update: (files: FileAnswer[]) => FileAnswer[]) =>
        apply({ ...latest.current, [id]: update((latest.current[id] as FileAnswer[] | undefined) ?? []) });

    useEffect(() => {
        const onHide = () => document.visibilityState === 'hidden' && void flush();
        document.addEventListener('visibilitychange', onHide);
        return () => document.removeEventListener('visibilitychange', onHide);
    }, [flush]);

    return { answers, saveState, change, changeFiles, flush };
}
