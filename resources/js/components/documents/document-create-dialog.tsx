import { router, usePage } from '@inertiajs/react';
import { Eye, FileUp, Lock, Plus, X } from 'lucide-react';
import { useState } from 'react';

import { toFormData } from '@/components/nebula/schema-form';
import type { DocumentProjectOption, FolderResource } from '@/components/documents/types';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import type { SharedData } from '@/types';

interface Props {
    // project scope: locked to one project. omit for the global list.
    project?: { uuid: string; name: string };
    // global scope: projects the viewer may author in (personal is always allowed).
    projects?: DocumentProjectOption[];
    // folder the browser is currently in: new documents land there when the
    // chosen target matches the folder's scope.
    folder?: FolderResource | null;
}

const PERSONAL = 'personal';
const targetFor = (value: string) => (value === PERSONAL ? '/dashboard/documents' : `/dashboard/projects/${value}/documents`);

const formatSize = (bytes: number) => {
    const units = ['B', 'KB', 'MB', 'GB'];
    let value = bytes;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    return `${value.toFixed(value < 10 && unit > 0 ? 1 : 0)} ${units[unit]}`;
};

// create a document: pick where it lives, then either create a blank rich-text
// document or upload a file. a dropped/selected file uploads; otherwise a blank
// rich document is created and opened in the editor.
export function DocumentCreateDialog({ project, projects = [], folder = null }: Props) {
    const projectScoped = !!project;
    const isClient = usePage<SharedData>().props.auth.user?.is_client ?? false;

    const [open, setOpen] = useState(false);
    const [target, setTarget] = useState(projectScoped ? project!.uuid : PERSONAL);
    const [file, setFile] = useState<File | null>(null);
    const [dragging, setDragging] = useState(false);
    const [loading, setLoading] = useState(false);
    const [clientSees, setClientSees] = useState(false);

    const inProject = target !== PERSONAL;
    const projectName = projectScoped ? project!.name : (projects.find((p) => p.uuid === target)?.name ?? '');

    const reset = () => {
        setTarget(projectScoped ? project!.uuid : PERSONAL);
        setFile(null);
        setDragging(false);
        setClientSees(false);
    };

    // the current folder only applies when the chosen target matches its scope
    // (same project, or personal folder + personal target).
    const folderFor = (value: string) => {
        if (!folder) return null;
        const scope = folder.project?.uuid ?? PERSONAL;
        return scope === value ? folder.uuid : null;
    };

    const submit = () => {
        setLoading(true);
        const url = targetFor(target);
        const targetFolder = folderFor(target);

        // only the team decides whether the client sees a project document
        const client = inProject && !isClient && clientSees ? 'read' : 'none';
        const payload = file
            ? toFormData({ type: 'file', title: file.name, file, folder: targetFolder, client })
            : { type: 'rich', title: t('documents:untitled'), content: [], folder: targetFolder, client };

        router.post(url, payload, {
            onSuccess: () => {
                setOpen(false);
                reset();
            },
            onFinish: () => setLoading(false),
        });
    };

    const onDrop = (e: React.DragEvent) => {
        e.preventDefault();
        setDragging(false);
        const dropped = e.dataTransfer.files?.[0];
        if (dropped) setFile(dropped);
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) reset();
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm">
                    <Plus className="size-4" />
                    {t('documents:create')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('documents:create')}</DialogTitle>
                    <DialogDescription>{t('documents:create_description')}</DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="space-y-2">
                        <Label>{t('documents:location')}</Label>
                        <Select value={target} onValueChange={setTarget} disabled={projectScoped}>
                            <SelectTrigger className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {projectScoped ? (
                                    <SelectItem value={project!.uuid}>{project!.name}</SelectItem>
                                ) : (
                                    <>
                                        <SelectItem value={PERSONAL}>{t('documents:personal')}</SelectItem>
                                        {projects.map((p) => (
                                            <SelectItem key={p.uuid} value={p.uuid}>
                                                {p.name}
                                            </SelectItem>
                                        ))}
                                    </>
                                )}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="relative flex items-center">
                        <span className="h-px flex-1 bg-border" />
                        <span className="px-3 text-xs uppercase tracking-wide text-muted-foreground">{t('documents:or_upload')}</span>
                        <span className="h-px flex-1 bg-border" />
                    </div>

                    {file ? (
                        <div className="flex items-center gap-3 rounded-md border px-3 py-2.5">
                            <FileUp className="size-4 shrink-0 text-muted-foreground" />
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-sm font-medium">{file.name}</span>
                                <span className="block text-xs text-muted-foreground">{formatSize(file.size)}</span>
                            </span>
                            <Button variant="ghost" size="icon" className="size-7" onClick={() => setFile(null)}>
                                <X className="size-4" />
                            </Button>
                        </div>
                    ) : (
                        <label
                            onDragOver={(e) => {
                                e.preventDefault();
                                setDragging(true);
                            }}
                            onDragLeave={() => setDragging(false)}
                            onDrop={onDrop}
                            className={cn(
                                'flex cursor-pointer flex-col items-center justify-center gap-2 rounded-md border border-dashed px-6 py-8 text-center transition-colors',
                                dragging ? 'border-primary bg-accent' : 'hover:bg-muted',
                            )}
                        >
                            <FileUp className="size-6 text-muted-foreground" />
                            <span className="text-sm text-muted-foreground">{t('documents:drop_hint')}</span>
                            <input type="file" className="hidden" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
                        </label>
                    )}

                    {inProject && !isClient && (
                        <label className="flex cursor-pointer items-start justify-between gap-3 rounded-md border px-3 py-2.5">
                            <span className="flex items-start gap-2">
                                {clientSees ? <Eye className="mt-0.5 size-4 shrink-0 text-warning-ink" aria-hidden /> : <Lock className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />}
                                <span className="space-y-0.5">
                                    <span className="block text-sm font-medium">{t('documents:let_client_see')}</span>
                                    <span className="block text-xs text-muted-foreground">
                                        {clientSees ? t('documents:client_can_see_long') : t('documents:team_only_long')}
                                    </span>
                                </span>
                            </span>
                            <Switch checked={clientSees} onCheckedChange={setClientSees} aria-label={t('documents:let_client_see')} />
                        </label>
                    )}

                    {inProject && isClient && (
                        <p className="flex items-start gap-2 rounded-md bg-muted px-3 py-2.5 text-sm">
                            <Lock className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
                            {t('documents:client_upload_access', { project: projectName })}
                        </p>
                    )}
                </div>

                <DialogFooter>
                    <Button variant="outline" onClick={() => setOpen(false)} disabled={loading}>
                        {t('common:cancel')}
                    </Button>
                    <Button onClick={submit} disabled={loading}>
                        {file ? t('documents:upload') : t('documents:create')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
