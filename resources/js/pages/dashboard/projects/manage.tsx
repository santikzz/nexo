import { z } from 'zod';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Save, Trash2 } from 'lucide-react';

import { AdminLayout } from '@/components/admin/admin-layout';
import { ConfirmDeleteDialog } from '@/components/nebula/confirm-delete-dialog';
import { ColorPicker, ColorPickerHue, ColorPickerSelection } from '@/components/nebula/color-picker';
import { DangerCard } from '@/components/nebula/danger-card';
import { Panel } from '@/components/nebula/panel';
import { fileFieldValue, SchemaForm, toFormData } from '@/components/nebula/schema-form';
import type { FieldConfig } from '@/components/nebula/schema-form/types';
import { UserMultiSelect, type AssignableUser } from '@/components/nebula/user-multi-select';
import { ProjectAvatar } from '@/components/projects/project-meta';
import { ProjectMembersPanel, type ProjectMember } from '@/components/projects/project-members-panel';
import { TaskColumnsPanel, type EditableColumn } from '@/components/projects/task-columns-panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { currencyOptions } from '@/lib/money';
import type { BreadcrumbItem, SharedData } from '@/types';

const DEFAULT_COLOR = '#64748b';

interface ProjectData {
    id: number;
    uuid: string;
    name: string;
    description?: string | null;
    status: string;
    color: string;
    currency: string;
    logo?: string | null;
    user_ids: number[];
    users: ProjectMember[];
}

interface Props {
    project?: ProjectData;
    statuses: string[];
    assignableUsers: AssignableUser[];
    permissionCatalog?: string[];
    columns?: EditableColumn[];
    taskStatuses?: string[];
}

const schema = z.object({
    name: z.string().min(2),
    description: z.string().optional().or(z.literal('')),
    status: z.string().min(1),
    color: z.string().regex(/^#[0-9a-fA-F]{6}$/),
    currency: z.string().length(3),
    logo: z.any().optional(),
    user_ids: z.array(z.number()).optional(),
});

export default function ManageProject({ project, statuses, assignableUsers, permissionCatalog = [], columns = [], taskStatuses = [] }: Props) {
    const { errors } = usePage<SharedData>().props;
    const [loading, setLoading] = useState(false);

    const isEdit = !!project;
    const title = isEdit ? project.name : t('projects:create');

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:projects'), href: '/dashboard/projects' },
        ...(isEdit ? [{ title: project.name, href: `/dashboard/projects/${project.uuid}` }] : []),
        {
            title: isEdit ? t('projects:settings') : title,
            href: isEdit ? `/dashboard/projects/${project.uuid}/edit` : '/dashboard/projects/create',
        },
    ];

    const fields: FieldConfig[] = [
        { name: 'name', component: 'input', label: t('common:name'), required: true, colSpan: 2 },
        { name: 'description', component: 'textarea', label: t('projects:description'), rows: 4, colSpan: 2 },
        {
            name: 'status',
            component: 'select',
            label: t('common:status'),
            required: true,
            options: statuses.map((s) => ({ label: t(`projects:status_${s}`), value: s })),
        },
        {
            name: 'currency',
            component: 'select',
            label: t('projects:currency'),
            description: t('projects:currency_hint'),
            required: true,
            searchable: true,
            options: currencyOptions(),
        },
        {
            name: 'color',
            component: 'custom',
            label: t('projects:color'),
            description: t('projects:color_hint'),
            render: (field) => (
                <div className="flex items-center gap-2">
                    <Popover>
                        <PopoverTrigger asChild>
                            <button
                                type="button"
                                className="size-8 shrink-0 rounded-md border"
                                style={{ backgroundColor: field.value || DEFAULT_COLOR }}
                                aria-label={t('projects:color')}
                            />
                        </PopoverTrigger>
                        <PopoverContent className="w-64 space-y-3" align="start">
                            <ColorPicker value={field.value || DEFAULT_COLOR} onChange={field.onChange} className="gap-3">
                                <ColorPickerSelection className="h-32" />
                                <ColorPickerHue />
                            </ColorPicker>
                        </PopoverContent>
                    </Popover>
                    <Input value={field.value ?? ''} onChange={(e) => field.onChange(e.target.value)} placeholder={DEFAULT_COLOR} />
                </div>
            ),
        },
        {
            name: 'logo',
            component: 'file',
            label: t('projects:logo'),
            description: t('projects:logo_hint'),
            accept: 'image/*',
            maxSizeMb: 5,
        },
        // on edit, members live in their own panel below
        ...(isEdit
            ? []
            : [
                  {
                      name: 'user_ids',
                      component: 'custom',
                      label: t('projects:members'),
                      description: t('projects:members_hint'),
                      colSpan: 2,
                      render: (field) => (
                          <UserMultiSelect
                              users={assignableUsers}
                              value={field.value ?? []}
                              onChange={field.onChange}
                              placeholder={t('projects:select_members')}
                          />
                      ),
                  } satisfies FieldConfig,
              ]),
    ];

    const onSubmit = (data: z.infer<typeof schema>) => {
        setLoading(true);
        const onFinish = () => setLoading(false);
        const body = toFormData({ ...data, logo: fileFieldValue(data.logo) });

        if (isEdit) {
            router.post(`/dashboard/projects/${project.uuid}`, body, { preserveScroll: true, onFinish });
            return;
        }

        router.post('/dashboard/projects', body, { onFinish });
    };

    const destroy = () => {
        if (!project) return;
        router.delete(`/dashboard/projects/${project.uuid}`);
    };

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={title}>
            <div className="mx-auto w-full max-w-3xl space-y-4">
                <header className="flex items-center gap-3">
                    {isEdit && <ProjectAvatar project={project} className="size-10 text-lg" />}
                    <div className="min-w-0 space-y-0.5">
                        <h1 className="truncate text-xl font-semibold tracking-tight">{isEdit ? t('projects:settings') : title}</h1>
                        <p className="text-sm text-muted-foreground">{t(isEdit ? 'projects:edit_description' : 'projects:create_description')}</p>
                    </div>
                </header>

                <Panel title={t('projects:general')}>
                    <SchemaForm
                        schema={schema}
                        fields={fields}
                        defaultValues={
                            isEdit
                                ? {
                                      name: project.name,
                                      description: project.description ?? '',
                                      status: project.status,
                                      color: project.color,
                                      currency: project.currency,
                                      logo: project.logo ?? undefined,
                                  }
                                : { status: 'active', color: DEFAULT_COLOR, currency: 'USD', user_ids: [] }
                        }
                        serverErrors={errors}
                        loading={loading}
                        onSubmit={onSubmit}
                        submitLabel={t('common:save')}
                        submitIcon={Save}
                        onCancel={() => router.get(isEdit ? `/dashboard/projects/${project.uuid}` : '/dashboard/admin/projects')}
                        cancelLabel={t('common:cancel')}
                    />
                </Panel>

                {isEdit && (
                    <>
                        <ProjectMembersPanel
                            projectUuid={project.uuid}
                            members={project.users}
                            assignableUsers={assignableUsers}
                            catalog={permissionCatalog}
                        />

                        <div id="columns" className="scroll-mt-20">
                            <TaskColumnsPanel projectUuid={project.uuid} columns={columns} statuses={taskStatuses} />
                        </div>

                        <DangerCard className="flex-col gap-3 sm:flex-row sm:items-center">
                            <div className="space-y-0.5">
                                <p className="text-sm font-semibold">{t('projects:delete_title')}</p>
                                <p className="text-sm text-muted-foreground">{t('projects:delete_description')}</p>
                            </div>
                            <ConfirmDeleteDialog onConfirm={destroy} title={t('projects:delete_title')} description={t('projects:delete_description')}>
                                <Button variant="destructive" size="sm" className="shrink-0">
                                    <Trash2 className="size-4" />
                                    {t('projects:delete')}
                                </Button>
                            </ConfirmDeleteDialog>
                        </DangerCard>
                    </>
                )}
            </div>
        </AdminLayout>
    );
}
