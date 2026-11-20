import { useEffect, useRef } from 'react';

const SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

declare global {
    interface Window {
        turnstile?: {
            render: (el: HTMLElement, opts: Record<string, unknown>) => string;
            remove: (id: string) => void;
            reset: (id: string) => void;
        };
    }
}

function loadScript(): Promise<void> {
    if (window.turnstile) return Promise.resolve();

    const existing = document.querySelector<HTMLScriptElement>(`script[src="${SCRIPT_SRC}"]`);
    if (existing) {
        return new Promise((resolve) => {
            if (window.turnstile) return resolve();
            existing.addEventListener('load', () => resolve(), { once: true });
        });
    }

    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT_SRC;
        script.async = true;
        script.defer = true;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error('Failed to load Turnstile'));
        document.head.appendChild(script);
    });
}

type Props = {
    siteKey: string;
    action: string;
    onVerify: (token: string) => void;
    onExpire?: () => void;
    /** bump after a failed submit: a token is single-use, so the widget has to issue a new one */
    resetKey?: number;
};

export function Turnstile({ siteKey, action, onVerify, onExpire, resetKey = 0 }: Props) {
    const containerRef = useRef<HTMLDivElement>(null);
    const widgetRef = useRef<string | undefined>(undefined);
    const callbacks = useRef({ onVerify, onExpire });

    // the widget is rendered once; it always calls the latest handlers
    useEffect(() => {
        callbacks.current = { onVerify, onExpire };
    });

    useEffect(() => {
        if (!containerRef.current) return;

        let cancelled = false;
        const container = containerRef.current;

        loadScript()
            .then(() => {
                if (cancelled || !window.turnstile) return;
                widgetRef.current = window.turnstile.render(container, {
                    sitekey: siteKey,
                    action,
                    theme: 'auto',
                    callback: (token: string) => callbacks.current.onVerify(token),
                    'expired-callback': () => callbacks.current.onExpire?.(),
                });
            })
            .catch(() => {});

        return () => {
            cancelled = true;
            if (widgetRef.current && window.turnstile) window.turnstile.remove(widgetRef.current);
            widgetRef.current = undefined;
        };
    }, [siteKey, action]);

    // the server consumes the token on its first check, whether or not the rest of
    // the form validated. after a failed submit the widget must hand out a fresh
    // one, or the next attempt fails on the captcha alone.
    useEffect(() => {
        if (resetKey === 0 || !widgetRef.current || !window.turnstile) return;

        callbacks.current.onExpire?.();
        window.turnstile.reset(widgetRef.current);
    }, [resetKey]);

    return <div ref={containerRef} className="flex min-h-[65px] justify-center" />;
}
