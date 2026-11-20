const escapeRegExp = (value: string) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

// renders text with case-insensitive matches of the query wrapped in <mark>.
// plain react nodes, no html injection.
export function HighlightText({ text, query }: { text: string; query?: string | null }) {
    const term = query?.trim();

    if (!term) return <>{text}</>;

    const parts = text.split(new RegExp(`(${escapeRegExp(term)})`, 'gi'));

    return (
        <>
            {parts.map((part, i) =>
                part.toLowerCase() === term.toLowerCase() ? (
                    <mark key={i} className="bg-transparent font-semibold text-foreground underline decoration-primary decoration-2 underline-offset-2">
                        {part}
                    </mark>
                ) : (
                    part
                ),
            )}
        </>
    );
}
