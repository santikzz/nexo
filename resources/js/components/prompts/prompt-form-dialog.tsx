import { router, usePage } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { useState } from 'react';
import { z } from 'zod';

import { SchemaForm } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import { ShareManager } from '@/components/share-manager';
import type { DocumentPermission } from '@/components/documents/types';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Separator } from '@/components/ui/separator';
import type { SharedData } from '@/types';

const promptSchema = z.object({
    title: z.string().min(1),
    description: z.string().optional(),
    content: z.string().min(1),
    tags: z.array(z.string()).optional(),
    is_context: z.boolean().optional(),
});

type PromptFormValues = z.infer<typeof promptSchema>;

export interface PromptMember {
    id: number;
    name: string;
    avatar?: string | null;
    permission: DocumentPermission;
}

export interface InvitableUser {
    id: number;
    name: string;
    is_client?: boolean;
}

export interface EditablePrompt {
    uuid: string;
    title: string;
    description: string | null;
    content: string;
    tags: string[];
    is_context: boolean;
    members: PromptMember[];
    can: { update: boolean; delete: boolean; share: boolean };
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    // null creates a new prompt, otherwise edits the given one.
    prompt: EditablePrompt | null;
    tagSuggestions: string[];
    invitableUsers: InvitableUser[];
}

export function PromptFormDialog({ open, onOpenChange, prompt, tagSuggestions, invitableUsers }: Props) {
    const { errors } = usePage<SharedData>().props;
    const [loading, setLoading] = useState(false);

    const fields: FieldConfig[] = [
        { name: 'title', component: 'input', label: t('prompts:title'), required: true, colSpan: 2 },
        {
            name: 'description',
            component: 'textarea',
            label: t('prompts:description'),
            description: t('prompts:description_hint'),
            rows: 3,
            colSpan: 2,
        },
        {
            name: 'content',
            component: 'textarea',
            label: t('prompts:content'),
            description: t('prompts:content_hint'),
            required: true,
            rows: 10,
            inputClassName: 'font-mono text-sm',
            colSpan: 2,
        },
        {
            name: 'tags',
            component: 'tags',
            label: t('prompts:tags'),
            placeholder: t('prompts:tags_placeholder'),
            options: tagSuggestions,
            colSpan: 2,
        },
        {
            name: 'is_context',
            component: 'switch',
            label: t('prompts:is_context'),
            description: t('prompts:is_context_hint'),
            colSpan: 2,
        },
    ];

    const defaultValues: Partial<PromptFormValues> = prompt
        ? {
              title: prompt.title,
              description: prompt.description ?? '',
              content: prompt.content,
              tags: prompt.tags,
              is_context: prompt.is_context,
          }
        : { tags: [], is_context: false };

    const onSubmit = (data: PromptFormValues) => {
        setLoading(true);
        const options = {
            onSuccess: () => onOpenChange(false),
            onFinish: () => setLoading(false),
        };

        if (prompt) {
            router.put(`/dashboard/prompts/${prompt.uuid}`, data, options);
            return;
        }

        router.post('/dashboard/prompts', data, options);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{prompt ? t('prompts:edit') : t('prompts:create')}</DialogTitle>
                </DialogHeader>
                <SchemaForm
                    key={prompt?.uuid ?? 'create'}
                    schema={promptSchema}
                    fields={fields}
                    defaultValues={defaultValues}
                    serverErrors={errors}
                    loading={loading}
                    onSubmit={onSubmit}
                    submitLabel={t('common:save')}
                    submitIcon={Save}
                    onCancel={() => onOpenChange(false)}
                    cancelLabel={t('common:cancel')}
                />

                {prompt?.can.share && (
                    <>
                        <Separator />
                        <div className="space-y-2">
                            <div>
                                <p className="text-[13px] font-semibold">{t('prompts:shared_with')}</p>
                                <p className="text-xs text-muted-foreground">{t('prompts:share_hint')}</p>
                            </div>
                            <ShareManager baseUrl={`/dashboard/prompts/${prompt.uuid}/members`} entries={prompt.members} people={invitableUsers} />
                        </div>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
