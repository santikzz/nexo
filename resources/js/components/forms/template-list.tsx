import { Link, router } from '@inertiajs/react';
import { Copy, Plus, Send, SquarePen, Trash2 } from 'lucide-react';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Button } from '@/components/ui/button';

import type { FormTemplateSummary } from './types';

const BASE = '/dashboard/forms/templates';

export function TemplateList({ templates, onSend }: { templates: FormTemplateSummary[]; onSend: (template: string) => void }) {
    return (
        <div className="space-y-4">
            <Button asChild>
                <Link href={`${BASE}/create`}>
                    <Plus className="size-4" />
                    {t('forms:template_new')}
                </Link>
            </Button>

            {templates.length === 0 ? (
                <p className="rounded-lg border p-6 text-center text-sm text-muted-foreground">{t('forms:templates_empty')}</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {templates.map((template) => (
                        <li key={template.uuid} className="flex flex-wrap items-center gap-3 p-4">
                            <div className="min-w-0 flex-1">
                                <Link href={`${BASE}/${template.uuid}/edit`} className="font-medium underline-offset-4 hover:underline">
                                    {template.name}
                                </Link>
                                <p className="truncate text-sm text-muted-foreground">
                                    {t('forms:template_counts', { questions: template.questions_count, sections: template.sections_count })}
                                </p>
                            </div>
                            <div className="flex items-center gap-1">
                                <Button variant="outline" size="sm" onClick={() => onSend(template.uuid)}>
                                    <Send className="size-4" />
                                    {t('forms:send')}
                                </Button>
                                <Button variant="ghost" size="icon" asChild>
                                    <Link href={`${BASE}/${template.uuid}/edit`} aria-label={t('common:edit')}>
                                        <SquarePen className="size-4" />
                                    </Link>
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('forms:duplicate')}
                                    onClick={() => router.post(`${BASE}/${template.uuid}/duplicate`)}
                                >
                                    <Copy className="size-4" />
                                </Button>
                                <ConfirmDeleteSimpleDialog
                                    onConfirm={() => router.delete(`${BASE}/${template.uuid}`)}
                                    title={t('forms:template_delete_title')}
                                    description={t('forms:template_delete_description')}
                                >
                                    <Button variant="ghost" size="icon" className="text-destructive" aria-label={t('common:delete')}>
                                        <Trash2 className="size-4" />
                                    </Button>
                                </ConfirmDeleteSimpleDialog>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
