// templating engine for prompts. placeholders use the {{variable_name}} syntax.
// a variable can be filled with plain text or a live reference to another prompt,
// whose content is rendered inline (with cycle + depth guards).

export const VAR_RE = /\{\{\s*([a-zA-Z0-9_-]+)\s*\}\}/g;

const MAX_DEPTH = 5;

export type Fill = { mode: 'text'; text: string } | { mode: 'prompt'; promptUuid: string };

export type Fills = Record<string, Fill>;

export interface ReferencablePrompt {
    uuid: string;
    title: string;
    content: string;
}

// unique variable names in first-seen order.
export function extractVariables(content: string): string[] {
    const seen = new Set<string>();
    for (const match of content.matchAll(VAR_RE)) {
        seen.add(match[1]);
    }
    return [...seen];
}

// replaces every {{var}} in content. unfilled variables and unresolvable references
// are left as their literal {{var}} token so the gap stays visible in the output.
export function renderPrompt(
    content: string,
    fills: Fills,
    byUuid: Record<string, ReferencablePrompt>,
    visited: Set<string> = new Set(),
    depth = 0,
): string {
    return content.replace(VAR_RE, (literal, name: string) => {
        const fill = fills[name];
        if (!fill) return literal;

        if (fill.mode === 'text') return fill.text ?? '';

        const ref = byUuid[fill.promptUuid];
        if (!ref || visited.has(ref.uuid) || depth >= MAX_DEPTH) return literal;

        return renderPrompt(ref.content, fills, byUuid, new Set(visited).add(ref.uuid), depth + 1);
    });
}
