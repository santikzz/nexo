import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect } from 'react';

import { ButtonLoader } from '@/components/nebula/button-loader';
import { RichTextEditor } from '@/components/nebula/rich-text';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { TagMultiSelect } from '@/components/tasks/tag-multi-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { IssuePriority, IssueStatusDot } from './issue-meta';
import type { AssignableUser, Issue, IssueProject, IssueTag } from './types';

const UNASSIGNED = 'none';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    project: IssueProject;
    issue: Issue | null;
    statuses: string[];
    priorities: string[];
    assignableUsers: AssignableUser[];
    tags: IssueTag[];
    canTriage: boolean;
}

interface IssueForm {
    title: string;
    description: string;
    status: string;
    priority: string;
    assigned_to: string;
    tag_ids: number[];
}

const emptyForm = (statuses: string[], priorities: string[]): IssueForm => ({
    title: '',
    description: '',
    status: statuses[0] ?? 'open',
    priority: priorities[1] ?? priorities[0] ?? 'medium',
    assigned_to: UNASSIGNED,
    tag_ids: [],
});

export function IssueFormDialog({ open, onOpenChange, project, issue, statuses, priorities, assignableUsers, tags, canTriage }: Props) {
    const isEdit = !!issue;

    const { data, setData, errors, processing, transform, post, put, reset, clearErrors } = useForm<IssueForm>(
        emptyForm(statuses, priorities),
    );

    useEffect(() => {
        if (!open) return;
        clearErrors();
        if (issue) {
            setData({
                title: issue.title,
                description: issue.description ?? '',
                status: issue.status,
                priority: issue.priority,
                assigned_to: issue.assignee ? String(issue.assignee.id) : UNASSIGNED,
                tag_ids: issue.tags.map((tag) => tag.id),
            });
        } else {
            reset();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, issue]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        transform((d) => ({
            ...d,
            assigned_to: d.assigned_to === UNASSIGNED ? null : d.assigned_to,
        }));

        if (isEdit) {
            put(`/dashboard/projects/${project.uuid}/issues/${issue!.uuid}`, {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
            });
        } else {
            post(`/dashboard/projects/${project.uuid}/issues`, {
                preserveScroll: true,
                onSuccess: () => {
                    reset();
                    onOpenChange(false);
                },
            });
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[92vh] flex-col gap-0 sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{isEdit ? t('issues:edit') : t('issues:create')}</DialogTitle>
                    <DialogDescription>{t('issues:form_description')}</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="flex flex-1 flex-col gap-4 overflow-hidden py-4">
                    <div className="space-y-2">
                        <Label htmlFor="title">{t('issues:summary')}</Label>
                        <Input
                            id="title"
                            value={data.title}
                            onChange={(e) => setData('title', e.target.value)}
                            autoFocus
                        />
                        {errors.title && <p className="text-sm text-destructive">{errors.title}</p>}
                    </div>

                    <div className="flex min-h-0 flex-1 flex-col space-y-2">
                        <Label>{t('issues:description')}</Label>
                        <RichTextEditor
                            value={data.description}
                            onChange={(html) => setData('description', html)}
                            placeholder={t('issues:description_placeholder')}
                            className="h-72 min-h-0 sm:h-80"
                        />
                        {errors.description && <p className="text-sm text-destructive">{errors.description}</p>}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        {canTriage && (
                            <>
                                <div className="space-y-2">
                                    <Label>{t('common:status')}</Label>
                                    <Select value={data.status} onValueChange={(v) => setData('status', v)}>
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {statuses.map((s) => (
                                                <SelectItem key={s} value={s}>
                                                    <IssueStatusDot status={s} />
                                                    {t(`issues:status_${s}`)}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-2">
                                    <Label>{t('issues:assignee')}</Label>
                                    <Select value={data.assigned_to} onValueChange={(v) => setData('assigned_to', v)}>
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={UNASSIGNED}>{t('issues:unassigned')}</SelectItem>
                                            {assignableUsers.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    <UserAvatar user={{ name: u.name, avatar: u.avatar ?? undefined }} className="size-5 text-[9px]" />
                                                    {u.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {errors.assigned_to && <p className="text-sm text-destructive">{errors.assigned_to}</p>}
                                </div>
                            </>
                        )}

                        <div className="space-y-2">
                            <Label>{t('issues:priority')}</Label>
                            <Select value={data.priority} onValueChange={(v) => setData('priority', v)}>
                                <SelectTrigger className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {priorities.map((p) => (
                                        <SelectItem key={p} value={p}>
                                            <IssuePriority priority={p} />
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-2">
                            <Label>{t('issues:tags')}</Label>
                            <TagMultiSelect
                                tags={tags}
                                value={data.tag_ids}
                                onChange={(v) => setData('tag_ids', v)}
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            {t('common:cancel')}
                        </Button>
                        <ButtonLoader type="submit" loading={processing} icon={isEdit ? undefined : Plus}>
                            {isEdit ? t('common:save') : t('issues:create')}
                        </ButtonLoader>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
