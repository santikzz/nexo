import { router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';

import type { ClientFormSummary, FormTemplateSummary, ProjectOption } from './types';

interface Props {
    onClose: () => void;
    projects: ProjectOption[];
    // creating: the templates to choose from and what comes picked
    templates?: FormTemplateSummary[];
    initialTemplate?: string;
    initialProject?: string;
    // editing
    form?: ClientFormSummary;
}

const NO_PROJECT = 'none';

// create a form for a client, or change who it is for, its project and if it is open
export function FormDetailsDialog({ onClose, projects, templates = [], initialTemplate = '', initialProject, form }: Props) {
    const [template, setTemplate] = useState(initialTemplate || (templates.length === 1 ? templates[0].uuid : ''));
    const [clientName, setClientName] = useState(form?.client_name ?? '');
    const [project, setProject] = useState(form?.project?.uuid ?? initialProject ?? NO_PROJECT);
    const [isOpen, setIsOpen] = useState(form?.is_open ?? true);
    const [saving, setSaving] = useState(false);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const data = { client_name: clientName, project: project === NO_PROJECT ? null : project };
        const options = { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false), onSuccess: onClose };

        if (form) router.put(`/dashboard/forms/${form.uuid}`, { ...data, is_open: isOpen }, options);
        else router.post('/dashboard/forms', { ...data, template }, options);
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-md">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{t(form ? 'forms:edit_title' : 'forms:send_title')}</DialogTitle>
                        <DialogDescription>{t(form ? 'forms:edit_description' : 'forms:send_description')}</DialogDescription>
                    </DialogHeader>

                    {!form && (
                        <div className="space-y-2">
                            <Label>{t('forms:template')}</Label>
                            <Select value={template} onValueChange={setTemplate}>
                                <SelectTrigger className="w-full" aria-label={t('forms:template')}>
                                    <SelectValue placeholder={t('forms:template_pick')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {templates.map((item) => (
                                        <SelectItem key={item.uuid} value={item.uuid}>
                                            {item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    <div className="space-y-2">
                        <Label htmlFor="client-name">{t('forms:client')}</Label>
                        <Input id="client-name" required maxLength={255} value={clientName} onChange={(event) => setClientName(event.target.value)} />
                    </div>

                    <div className="space-y-2">
                        <Label>{t('forms:project')}</Label>
                        <Select value={project} onValueChange={setProject}>
                            <SelectTrigger className="w-full" aria-label={t('forms:project')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NO_PROJECT}>{t('forms:no_project')}</SelectItem>
                                {projects.map((item) => (
                                    <SelectItem key={item.uuid} value={item.uuid}>
                                        {item.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-xs text-muted-foreground">{t('forms:project_hint')}</p>
                    </div>

                    {form && (
                        <Label className="flex items-start gap-3 font-normal">
                            <Switch checked={isOpen} onCheckedChange={setIsOpen} />
                            <span className="space-y-1">
                                <span className="block font-medium">{t('forms:is_open')}</span>
                                <span className="block text-xs text-muted-foreground">{t('forms:is_open_hint')}</span>
                            </span>
                        </Label>
                    )}

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('common:cancel')}
                        </Button>
                        <Button type="submit" disabled={saving || !clientName.trim() || (!form && !template)}>
                            {t(form ? 'common:save' : 'forms:create_link')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
