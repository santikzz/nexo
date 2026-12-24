import { router } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { Copy, Send, SquarePen, Trash2 } from 'lucide-react';
import { useState } from 'react';
import toast from 'react-hot-toast';

import { AdminLayout } from '@/components/admin/admin-layout';
import { answersAsText, AnswerView } from '@/components/forms/answer-view';
import { FormDetailsDialog } from '@/components/forms/form-details-dialog';
import { FormStatusBadge } from '@/components/forms/form-status-badge';
import { ShareFormDialog } from '@/components/forms/share-form-dialog';
import type { Answers, ClientFormSummary, FormSection, ProjectOption } from '@/components/forms/types';
import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import type { BreadcrumbItem } from '@/types';

interface Props {
    form: ClientFormSummary & { sections: FormSection[]; answers: Answers };
    projects: ProjectOption[];
}

export default function FormShow({ form, projects }: Props) {
    // ?share=1: the form was just created, the next thing to do is send its link
    const [sharing, setSharing] = useState(() => new URLSearchParams(window.location.search).has('share'));
    const [editing, setEditing] = useState(false);
    const [, copy] = useClipboard();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:forms'), href: '/dashboard/forms' },
        { title: form.client_name, href: `/dashboard/forms/${form.uuid}` },
    ];

    const copyAnswers = async () => {
        if (await copy(`# ${form.client_name}: ${form.name}\n\n${answersAsText(form.sections, form.answers)}`))
            toast.success(t('forms:answers_copied'));
        else toast.error(t('forms:copy_failed'));
    };

    const details = [
        form.name,
        form.project?.name,
        t('forms:answered_count', { answered: form.answered, total: form.questions_count }),
        form.submitted_at && t('forms:submitted_on', { date: format(parseISO(form.submitted_at), 'PPp') }),
    ].filter(Boolean);

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={form.client_name}>
            <div className="mx-auto w-full max-w-3xl space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-xl font-semibold">{form.client_name}</h1>
                            <FormStatusBadge form={form} />
                        </div>
                        <p className="text-sm text-muted-foreground">{details.join(' · ')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button size="sm" onClick={copyAnswers} disabled={form.answered === 0}>
                            <Copy className="size-4" />
                            {t('forms:copy_answers')}
                        </Button>
                        <Button variant="outline" size="sm" onClick={() => setSharing(true)} disabled={!form.is_open}>
                            <Send className="size-4" />
                            {t('forms:share')}
                        </Button>
                        <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
                            <SquarePen className="size-4" />
                            {t('common:edit')}
                        </Button>
                        <ConfirmDeleteSimpleDialog
                            onConfirm={() => router.delete(`/dashboard/forms/${form.uuid}`)}
                            title={t('forms:delete_title')}
                            description={t('forms:delete_description')}
                        >
                            <Button variant="ghost" size="icon" className="size-8 text-destructive" aria-label={t('common:delete')}>
                                <Trash2 className="size-4" />
                            </Button>
                        </ConfirmDeleteSimpleDialog>
                    </div>
                </div>

                {form.sections.map((section, index) => (
                    <section key={index} className="space-y-5 rounded-lg border p-5">
                        {section.title && <h2 className="font-semibold">{section.title}</h2>}
                        {section.questions.map((question) => (
                            <div key={question.id} className="space-y-1.5 text-sm">
                                <h3 className="font-medium">{question.label}</h3>
                                <AnswerView question={question} answer={form.answers[question.id]} formUuid={form.uuid} />
                            </div>
                        ))}
                    </section>
                ))}
            </div>

            {sharing && <ShareFormDialog form={form} onClose={() => setSharing(false)} />}
            {editing && <FormDetailsDialog form={form} projects={projects} onClose={() => setEditing(false)} />}
        </AdminLayout>
    );
}
