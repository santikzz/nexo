import { useMemo, useState, type ReactNode } from 'react';

import { Separator } from '@/components/ui/separator';

import { OutputPanel } from './output-panel';
import { extractVariables, renderPrompt, type Fill, type Fills, type ReferencablePrompt } from './template';
import { VariableForm } from './variable-form';

interface Props {
    content: string;
    injectablePrompts: ReferencablePrompt[];
    // rendered at the top of the left column (title, tags, actions).
    header?: ReactNode;
}

export function PromptPlayground({ content, injectablePrompts, header }: Props) {
    const [fills, setFills] = useState<Fills>({});

    const variables = useMemo(() => extractVariables(content), [content]);
    const byUuid = useMemo(
        () => Object.fromEntries(injectablePrompts.map((p) => [p.uuid, p])),
        [injectablePrompts],
    );

    const output = useMemo(() => renderPrompt(content, fills, byUuid), [content, fills, byUuid]);

    const setFill = (name: string, fill: Fill) => setFills((prev) => ({ ...prev, [name]: fill }));

    return (
        <div className="flex min-h-0 flex-1">
            <div className="flex w-1/2 min-w-0 flex-col gap-6 overflow-y-auto p-4">
                {header}
                <VariableForm variables={variables} fills={fills} prompts={injectablePrompts} onChange={setFill} />
            </div>

            <Separator orientation="vertical" className="self-stretch" />

            <div className="flex w-1/2 min-w-0 flex-col">
                <OutputPanel output={output} />
            </div>
        </div>
    );
}
