import { useState } from 'react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { PromptPlayground } from '@/components/nebula/prompt-template/prompt-playground';
import type { ReferencablePrompt } from '@/components/nebula/prompt-template/template';
import type { BreadcrumbItem } from '@/types';

interface Props {
    prompt: {
        uuid: string;
        title: string;
        description: string | null;
        content: string;
        tags: string[];
    };
    injectablePrompts: ReferencablePrompt[];
}

export default function ShowPrompt({ prompt, injectablePrompts }: Props) {
    const [descriptionExpanded, setDescriptionExpanded] = useState(false);

    // rough overflow check so the toggle only shows when the clamp actually hides text.
    const descriptionOverflows =
        !!prompt.description && (prompt.description.length > 240 || prompt.description.split('\n').length > 3);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:prompts'), href: '/dashboard/prompts' },
        { title: prompt.title, href: `/dashboard/prompts/${prompt.uuid}` },
    ];

    const header = (
        <div className="flex items-start justify-between gap-3">
            <div className="min-w-0 space-y-1">
                <h1 className="truncate text-xl font-semibold">{prompt.title}</h1>
                {prompt.description && (
                    <div>
                        <p className={`text-sm whitespace-pre-wrap text-muted-foreground ${descriptionExpanded ? '' : 'line-clamp-3'}`}>
                            {prompt.description}
                        </p>
                        {descriptionOverflows && (
                            <button
                                type="button"
                                className="text-xs font-medium text-muted-foreground underline-offset-2 hover:underline"
                                onClick={() => setDescriptionExpanded((expanded) => !expanded)}
                            >
                                {descriptionExpanded ? t('prompts:view_less') : t('prompts:view_more')}
                            </button>
                        )}
                    </div>
                )}
            </div>
        </div>
    );

    return (
        <AdminLayout
            breadcrumbs={breadcrumbs}
            title={prompt.title}
            className="p-0 rounded-none"
        >
            <PromptPlayground content={prompt.content} injectablePrompts={injectablePrompts} header={header} />
        </AdminLayout>
    );
}
