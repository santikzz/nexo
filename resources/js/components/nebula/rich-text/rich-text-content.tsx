import { cn } from '@/lib/utils';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { LinkPreviewCard } from '../link-preview/link-preview-card';

interface Props {
    html: string | null | undefined;
    className?: string;
}

// read-only renderer for content produced by RichTextEditor. link-preview nodes are
// saved as empty <div data-link-preview data-url> placeholders, so we mount a live
// preview card into each one after the html is set.
export function RichTextContent({ html, className }: Props) {
    const ref = useRef<HTMLDivElement>(null);
    const [previews, setPreviews] = useState<{ el: HTMLElement; url: string }[]>([]);

    useEffect(() => {
        if (!ref.current) return;
        const els = Array.from(ref.current.querySelectorAll<HTMLElement>('[data-link-preview]'));
        setPreviews(els.map((el) => ({ el, url: el.getAttribute('data-url') ?? '' })));
    }, [html]);

    if (!html) return null;

    return (
        <>
            <div
                ref={ref}
                className={cn('prose prose-sm max-w-none dark:prose-invert prose-img:rounded-md', className)}
                dangerouslySetInnerHTML={{ __html: html }}
            />
            {previews.map(({ el, url }, i) => createPortal(<LinkPreviewCard url={url} />, el, i))}
        </>
    );
}
