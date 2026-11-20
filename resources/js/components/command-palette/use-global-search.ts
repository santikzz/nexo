import axios from 'axios';
import { useEffect, useRef, useState } from 'react';

// one search hit, the same shape for every group (see SearchController)
export interface SearchResult {
    id: string;
    title: string;
    subtitle?: string | null;
    meta?: string | null;
    color?: string | null;
    avatar?: string | null;
    type?: string;
    href: string;
}

export const RESULT_GROUPS = ['tasks', 'issues', 'documents', 'people', 'prompts'] as const;

export type ResultGroup = (typeof RESULT_GROUPS)[number];

type SearchResults = Record<ResultGroup, SearchResult[]>;

const EMPTY = Object.fromEntries(RESULT_GROUPS.map((group) => [group, []])) as unknown as SearchResults;

// debounced global search against /dashboard/search. results are empty until the
// query reaches two characters; in-flight requests are cancelled when the query
// changes so only the latest response wins.
export function useGlobalSearch(query: string, enabled: boolean) {
    const [results, setResults] = useState<SearchResults>(EMPTY);
    const [loading, setLoading] = useState(false);
    const controller = useRef<AbortController | null>(null);

    useEffect(() => {
        const term = query.trim();

        if (!enabled || term.length < 2) {
            setResults(EMPTY);
            setLoading(false);
            return;
        }

        setLoading(true);
        const timeout = setTimeout(() => {
            controller.current?.abort();
            controller.current = new AbortController();

            axios
                .get<SearchResults>('/dashboard/search', { params: { q: term }, signal: controller.current.signal })
                .then(({ data }) => setResults({ ...EMPTY, ...data }))
                .catch((error) => {
                    if (!axios.isCancel(error)) setResults(EMPTY);
                })
                .finally(() => setLoading(false));
        }, 250);

        return () => clearTimeout(timeout);
    }, [query, enabled]);

    return { results, loading };
}
