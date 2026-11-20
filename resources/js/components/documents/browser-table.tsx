import { router } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import { ArrowDown, ArrowUp, ArrowUpDown, User } from 'lucide-react';
import { useMemo, type ReactNode } from 'react';

import { DocumentItemActions, FolderItemActions } from '@/components/documents/browser-item-actions';
import { DocumentVisibilityLabel } from '@/components/documents/document-access';
import { FolderShareLabel } from '@/components/documents/folder-share-dialog';
import { DocumentItemIcon, FolderItemIcon } from '@/components/documents/item-icon';
import type { DocumentResource, FolderResource } from '@/components/documents/types';
import { HighlightText } from '@/components/nebula/highlight-text';
import { UserAvatar } from '@/components/nebula/user-avatar';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import type { TableFilters } from '@/types/pagination';

const formatSize = (bytes: number | null) => {
    if (!bytes) return null;
    const units = ['B', 'KB', 'MB', 'GB'];
    let value = bytes;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    return `${value.toFixed(value < 10 && unit > 0 ? 1 : 0)} ${units[unit]}`;
};

interface Props {
    documents: DocumentResource[];
    folders: FolderResource[];
    filters: TableFilters;
    // global list shows where each item lives (sortable); project list shows the type.
    showLocation?: boolean;
    searchQuery?: string | null;
    onSort: (key: string) => void;
    onOpenFolder: (uuid: string) => void;
    onRenameDocument: (document: DocumentResource) => void;
    onMoveDocument: (document: DocumentResource) => void;
    onRenameFolder: (folder: FolderResource) => void;
    onMoveFolder: (folder: FolderResource) => void;
}

// one filesystem-style table: folders always on top, then documents, every row
// clickable. documents are sorted server-side; folders mirror the same sort
// client-side since the full set is already loaded.
export function BrowserTable({
    documents,
    folders,
    filters,
    showLocation = false,
    searchQuery = null,
    onSort,
    onOpenFolder,
    onRenameDocument,
    onMoveDocument,
    onRenameFolder,
    onMoveFolder,
}: Props) {
    const sortedFolders = useSortedFolders(folders, filters);

    return (
        <div className="overflow-hidden rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow className="hover:bg-transparent">
                        <SortableHead label={t('documents:title')} sortKey="title" filters={filters} onSort={onSort} />
                        {showLocation ? (
                            <SortableHead label={t('documents:location')} sortKey="project" filters={filters} onSort={onSort} className="hidden md:table-cell" />
                        ) : (
                            <TableHead className="hidden md:table-cell">{t('documents:type')}</TableHead>
                        )}
                        <SortableHead label={t('documents:owner')} sortKey="owner" filters={filters} onSort={onSort} className="hidden sm:table-cell" />
                        <SortableHead label={t('documents:modified')} sortKey="updated_at" filters={filters} onSort={onSort} className="hidden lg:table-cell" />
                        <TableHead className="w-12" />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {sortedFolders.map((folder) => (
                        <TableRow key={`folder-${folder.uuid}`} onClick={() => onOpenFolder(folder.uuid)} className="cursor-pointer">
                            <TableCell>
                                <span className="flex items-center gap-3">
                                    <FolderItemIcon className="size-5" />
                                    <span className="min-w-0">
                                        <span className="flex items-center gap-2">
                                            <span className="truncate font-medium">{folder.name}</span>
                                            <FolderShareLabel folder={folder} />
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {folder.children_count + folder.documents_count} {t('documents:items')}
                                        </span>
                                    </span>
                                </span>
                            </TableCell>
                            <TableCell className="hidden md:table-cell">
                                {showLocation ? (
                                    <LocationCell project={folder.project} />
                                ) : (
                                    <Badge variant="outline">{t('documents:folder')}</Badge>
                                )}
                            </TableCell>
                            <TableCell className="hidden sm:table-cell">
                                <OwnerCell creator={folder.creator} />
                            </TableCell>
                            <TableCell className="hidden text-muted-foreground lg:table-cell">
                                {formatDistanceToNow(new Date(folder.updated_at), { addSuffix: true })}
                            </TableCell>
                            <TableCell className="text-right">
                                <FolderItemActions folder={folder} onRename={onRenameFolder} onMove={onMoveFolder} />
                            </TableCell>
                        </TableRow>
                    ))}

                    {documents.map((document) => (
                        <TableRow
                            key={`document-${document.uuid}`}
                            onClick={() => router.visit(`/dashboard/documents/${document.uuid}`)}
                            className="cursor-pointer"
                        >
                            <TableCell>
                                <span className="flex items-center gap-3">
                                    <DocumentItemIcon document={document} className="size-5" />
                                    <span className="min-w-0">
                                        <span className="flex items-center gap-2">
                                            <span className="truncate font-medium">
                                                <HighlightText text={document.title} query={searchQuery} />
                                            </span>
                                            <DocumentVisibilityLabel document={document} compact />
                                        </span>
                                        {document.snippet ? (
                                            <span className="block max-w-md truncate text-xs text-muted-foreground">
                                                <HighlightText text={document.snippet} query={searchQuery} />
                                            </span>
                                        ) : (
                                            document.type === 'file' &&
                                            formatSize(document.size) && (
                                                <span className="block text-xs text-muted-foreground">{formatSize(document.size)}</span>
                                            )
                                        )}
                                    </span>
                                </span>
                            </TableCell>
                            <TableCell className="hidden md:table-cell">
                                {showLocation ? (
                                    <LocationCell project={document.project} />
                                ) : (
                                    <Badge variant="outline">{t(`documents:type_${document.type}`)}</Badge>
                                )}
                            </TableCell>
                            <TableCell className="hidden sm:table-cell">
                                <OwnerCell creator={document.creator} />
                            </TableCell>
                            <TableCell className="hidden text-muted-foreground lg:table-cell">
                                {formatDistanceToNow(new Date(document.updated_at), { addSuffix: true })}
                            </TableCell>
                            <TableCell className="text-right">
                                <DocumentItemActions document={document} onRename={onRenameDocument} onMove={onMoveDocument} />
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

function SortableHead({
    label,
    sortKey,
    filters,
    onSort,
    className,
}: {
    label: ReactNode;
    sortKey: string;
    filters: TableFilters;
    onSort: (key: string) => void;
    className?: string;
}) {
    // name ascending is the server default when no explicit sort is set.
    const active = filters.sort === sortKey || (!filters.sort && sortKey === 'title');
    const descending = filters.direction === 'desc';

    return (
        <TableHead className={className}>
            <button
                onClick={() => onSort(sortKey)}
                className="group flex items-center gap-1.5 font-medium hover:text-foreground"
            >
                {label}
                {active ? (
                    descending && filters.sort ? <ArrowDown className="size-3.5" /> : <ArrowUp className="size-3.5" />
                ) : (
                    <ArrowUpDown className="size-3.5 opacity-0 transition-opacity group-hover:opacity-50" />
                )}
            </button>
        </TableHead>
    );
}

function LocationCell({ project }: { project: { name: string; color?: string } | null }) {
    if (!project) {
        return (
            <span className="flex items-center gap-1.5 text-sm text-muted-foreground">
                <User className="size-3.5" />
                {t('documents:personal')}
            </span>
        );
    }

    return (
        <span className="flex items-center gap-2 text-sm text-muted-foreground">
            <span className="size-2.5 shrink-0 rounded-full" style={{ backgroundColor: project.color }} />
            {project.name}
        </span>
    );
}

function OwnerCell({ creator }: { creator: { name: string; avatar?: string | null } | null }) {
    if (!creator) {
        return <span className="text-muted-foreground">-</span>;
    }

    return (
        <span className="flex items-center gap-2">
            <UserAvatar user={{ name: creator.name, avatar: creator.avatar ?? undefined }} className="size-6 text-[10px]" />
            <span className="text-sm">{creator.name}</span>
        </span>
    );
}

// folders mirror the documents' server-side sort in memory: the accessible set
// is small and fully loaded, so no extra request is needed.
function useSortedFolders(folders: FolderResource[], filters: TableFilters) {
    return useMemo(() => {
        const key = filters.sort?.toString() || 'title';
        const direction = filters.sort && filters.direction === 'desc' ? -1 : 1;

        const value = (folder: FolderResource): string => {
            if (key === 'owner') return folder.creator?.name ?? '';
            if (key === 'project') return folder.project?.name ?? '';
            if (key === 'updated_at' || key === 'created_at') return folder.updated_at;
            return folder.name;
        };

        return [...folders].sort((a, b) => value(a).localeCompare(value(b), undefined, { sensitivity: 'base' }) * direction);
    }, [folders, filters.sort, filters.direction]);
}
