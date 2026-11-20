import { router } from '@inertiajs/react';
import { Check, Folder as FolderIcon, FolderUp } from 'lucide-react';
import { useMemo, useState } from 'react';

import type { DocumentResource, FolderResource, FolderTreeNode } from '@/components/documents/types';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    folderTree: FolderTreeNode[];
    // exactly one of the two is set: the document or the folder being moved.
    document?: DocumentResource | null;
    folder?: FolderResource | null;
}

// entries after a node with greater depth are its descendants in the flat
// depth-first tree; they stop at the next entry with depth <= the node's.
const descendantsOf = (tree: FolderTreeNode[], uuid: string): Set<string> => {
    const result = new Set<string>();
    const index = tree.findIndex((node) => node.uuid === uuid);
    if (index === -1) return result;

    for (let i = index + 1; i < tree.length && tree[i].depth > tree[index].depth; i++) {
        result.add(tree[i].uuid);
    }

    return result;
};

// move a document or folder into another folder (or to the root). targets are
// limited to the subject's scope; the server validates again.
export function MoveToFolderDialog({ open, onOpenChange, folderTree, document = null, folder = null }: Props) {
    const [target, setTarget] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);

    const subjectProjectUuid = document ? (document.project?.uuid ?? null) : (folder?.project?.uuid ?? null);
    const currentUuid = document ? (document.folder?.uuid ?? null) : (folder?.parent_uuid ?? null);
    const blocked = useMemo(
        () => (folder ? descendantsOf(folderTree, folder.uuid).add(folder.uuid) : new Set<string>()),
        [folderTree, folder],
    );

    const options = folderTree.filter((node) => node.project_uuid === subjectProjectUuid);

    const submit = () => {
        setLoading(true);

        const opts = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
            onFinish: () => setLoading(false),
        };

        if (document) {
            router.post(`/dashboard/documents/${document.uuid}/move`, { folder: target }, opts);
        } else if (folder) {
            router.put(`/dashboard/folders/${folder.uuid}`, { parent: target }, opts);
        }
    };

    const Row = ({ uuid, name, depth, disabled }: { uuid: string | null; name: string; depth: number; disabled?: boolean }) => {
        const selected = target === uuid;

        return (
            <button
                type="button"
                disabled={disabled}
                onClick={() => setTarget(uuid)}
                className={cn(
                    'flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors',
                    selected ? 'bg-accent text-accent-foreground' : 'hover:bg-muted',
                    disabled && 'pointer-events-none opacity-40',
                )}
                style={{ paddingLeft: `${depth * 16 + 8}px` }}
            >
                {uuid === null ? <FolderUp className="size-4 shrink-0 text-muted-foreground" /> : <FolderIcon className="size-4 shrink-0 text-muted-foreground" />}
                <span className="min-w-0 flex-1 truncate">{name}</span>
                {selected && <Check className="size-4 shrink-0" />}
            </button>
        );
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                onOpenChange(next);
                if (!next) setTarget(null);
            }}
        >
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{t('documents:move_to_folder')}</DialogTitle>
                </DialogHeader>

                <div className="max-h-72 space-y-0.5 overflow-y-auto">
                    <Row uuid={null} name={t('documents:no_folder')} depth={0} />
                    {options.map((node) => (
                        <Row key={node.uuid} uuid={node.uuid} name={node.name} depth={node.depth + 1} disabled={blocked.has(node.uuid)} />
                    ))}
                </div>

                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)} disabled={loading}>
                        {t('common:cancel')}
                    </Button>
                    <Button onClick={submit} disabled={loading || target === currentUuid}>
                        {t('documents:move')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
