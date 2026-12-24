import { router } from '@inertiajs/react';
import { Loader2, Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import toast from 'react-hot-toast';

import { AdminLayout } from '@/components/admin/admin-layout';
import { SectionEditor } from '@/components/forms/section-editor';
import { fromDrafts, newSection, questionProblem, type SectionDraft, toDraft } from '@/components/forms/template-draft';
import type { FormSection } from '@/components/forms/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { BreadcrumbItem } from '@/types';

interface Template {
    uuid: string;
    name: string;
    title: string;
    description: string | null;
    success_message: string | null;
    sections: FormSection[];
}

const LIST = '/dashboard/forms?tab=templates';

export default function FormTemplatePage({ template }: { template: Template | null }) {
    const [texts, setTexts] = useState({
        name: template?.name ?? '',
        title: template?.title ?? '',
        description: template?.description ?? '',
        success_message: template?.success_message ?? '',
    });
    const [sections, setSections] = useState<SectionDraft[]>(() => (template ? toDraft(template.sections) : [newSection()]));
    const [openId, setOpenId] = useState<string | null>(null);
    const [problems, setProblems] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const dirty = useRef(false);

    // a long template is easy to lose: ask before leaving with changes
    useEffect(() => {
        const onUnload = (event: BeforeUnloadEvent) => dirty.current && event.preventDefault();
        window.addEventListener('beforeunload', onUnload);
        const stop = router.on('before', ({ detail: { visit } }) => {
            if (dirty.current && visit.method === 'get' && !visit.prefetch) return window.confirm(t('forms:leave_confirm'));
        });
        return () => {
            window.removeEventListener('beforeunload', onUnload);
            stop();
        };
    }, []);

    const setText = (key: keyof typeof texts, value: string) => {
        dirty.current = true;
        setTexts((current) => ({ ...current, [key]: value }));
    };

    const updateSections = (next: SectionDraft[]) => {
        dirty.current = true;
        setSections(next);
    };

    const moveSection = (index: number, step: -1 | 1) => {
        const next = [...sections];
        [next[index], next[index + step]] = [next[index + step], next[index]];
        updateSections(next);
    };

    const save = () => {
        const found = sections.flatMap((section) =>
            section.questions.flatMap((question) => {
                const problem = questionProblem(question);
                return problem ? [[question.id, problem] as const] : [];
            }),
        );
        setProblems(Object.fromEntries(found));

        if (!texts.name.trim() || !texts.title.trim()) return void toast.error(t('forms:problem_name'));
        if (sections.some((section) => section.questions.length === 0)) return void toast.error(t('forms:problem_empty_section'));
        if (found.length > 0) {
            setOpenId(found[0][0]);
            return void toast.error(t(found[0][1]));
        }

        const data = { ...texts, sections: fromDrafts(sections) } as never;
        const options = {
            onStart: () => setSaving(true),
            onSuccess: () => {
                dirty.current = false;
            },
            onFinish: () => setSaving(false),
        };

        if (template) router.put(`/dashboard/forms/templates/${template.uuid}`, data, options);
        else router.post('/dashboard/forms/templates', data, options);
    };

    const title = template ? t('forms:template_edit') : t('forms:template_new');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:forms'), href: LIST },
        { title, href: '#' },
    ];

    // question numbers run across sections
    const firstNumbers = sections.map((_, index) => 1 + sections.slice(0, index).reduce((sum, section) => sum + section.questions.length, 0));

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={title}>
            <div className="mx-auto w-full max-w-3xl space-y-6">
                <h1 className="text-xl font-semibold">{title}</h1>

                <div className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="name">{t('forms:template_name')}</Label>
                        <Input id="name" maxLength={255} value={texts.name} onChange={(event) => setText('name', event.target.value)} />
                        <p className="text-xs text-muted-foreground">{t('forms:template_name_hint')}</p>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="title">{t('forms:template_title')}</Label>
                        <Input id="title" maxLength={255} value={texts.title} onChange={(event) => setText('title', event.target.value)} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="description">{t('forms:template_description')}</Label>
                        <Textarea
                            id="description"
                            rows={4}
                            maxLength={5000}
                            value={texts.description}
                            onChange={(event) => setText('description', event.target.value)}
                        />
                    </div>
                </div>

                <div className="space-y-4">
                    <div>
                        <h2 className="font-semibold">{t('forms:questions')}</h2>
                        <p className="text-sm text-muted-foreground">{t('forms:sections_hint')}</p>
                    </div>
                    {sections.map((section, index) => (
                        <SectionEditor
                            key={section.key}
                            section={section}
                            index={index}
                            total={sections.length}
                            firstNumber={firstNumbers[index]}
                            openId={openId}
                            problems={problems}
                            onOpen={setOpenId}
                            onChange={(next) => updateSections(sections.map((item) => (item.key === next.key ? next : item)))}
                            onMove={(step) => moveSection(index, step)}
                            onRemove={() => updateSections(sections.filter((item) => item.key !== section.key))}
                        />
                    ))}
                    <Button type="button" variant="outline" onClick={() => updateSections([...sections, newSection()])}>
                        <Plus className="size-4" />
                        {t('forms:add_section')}
                    </Button>
                </div>

                <div className="space-y-2">
                    <Label htmlFor="success">{t('forms:success_message')}</Label>
                    <Textarea
                        id="success"
                        rows={4}
                        maxLength={5000}
                        value={texts.success_message}
                        onChange={(event) => setText('success_message', event.target.value)}
                    />
                </div>

                <div className="sticky bottom-0 -mx-4 flex justify-end gap-2 border-t bg-background px-4 py-3">
                    <Button variant="outline" onClick={() => router.visit(LIST)}>
                        {t('common:cancel')}
                    </Button>
                    <Button onClick={save} disabled={saving}>
                        {saving && <Loader2 className="size-4 animate-spin" />}
                        {t('common:save')}
                    </Button>
                </div>
            </div>
        </AdminLayout>
    );
}
