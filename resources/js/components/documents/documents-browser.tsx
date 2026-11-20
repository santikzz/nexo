import { Link, router } from '@inertiajs/react';
import { FileUp, FolderOpen, FolderPlus, LayoutGrid, List, Loader2, Search, SearchX, Trash2, X } from 'lucide-react';
import { Fragment, useEffect, useRef, useState, type ReactNode } from 'react';

import { TablePagination } from '@/components/data-table/data-table';
import { BrowserTable } from '@/components/documents/browser-table';
import { DocumentRenameDialog } from '@/components/documents/document-rename-dialog';
import { DocumentsGrid } from '@/components/documents/documents-grid';
import { FolderFormDialog } from '@/components/documents/folder-form-dialog';
import { MoveToFolderDialog } from '@/components/documents/move-to-folder-dialog';
import type {
    DocumentResource,
    FolderBreadcrumbEntry,
    FolderResource,
    FolderTreeNode,
} from '@/components/documents/types';
import { toFormData } from '@/components/nebula/schema-form';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';
import type { PaginatedData, TableFilters } from '@/types/pagination';

interface Props {
    documents: PaginatedData<DocumentResource>;
    folders: FolderResource[];
    folderTree: FolderTreeNode[];
    currentFolder: FolderResource | null;
    breadcrumb: FolderBreadcrumbEntry[];
    filters: TableFilters;
    types: string[];
    // base path of this browser: folder navigation appends ?folder=...
    baseUrl: string;
    // label of the root breadcrumb crumb.
    rootLabel: string;
    showLocation?: boolean;
    createButton?: ReactNode;
    // endpoint a dropped file is uploaded to. omit to disable drag-and-drop upload.
    uploadTarget?: string;
    // endpoint new folders are created at. omit to hide the new-folder action.
    folderStoreUrl?: string;
}

// the documents browser: toolbar (create / search / type filter / view toggle),
// breadcrumb navigation, then one filesystem-style listing with folders and
// documents together, as a table or a cards grid. searching flattens results
// across all folders and shows snippets.
export function DocumentsBrowser({
    documents,
    folders,
    folderTree,
    currentFolder,
    breadcrumb,
    filters,
    types,
    baseUrl,
    rootLabel,
    showLocation = false,
    createButton = null,
    uploadTarget,
    folderStoreUrl,
}: Props) {
    const [view, setView] = useState<'table' | 'grid'>('table');
    const [search, setSearch] = useState(filters.search?.toString() || '');
    const [isSearching, setIsSearching] = useState(false);
    const [movingDocument, setMovingDocument] = useState<DocumentResource | null>(null);
    const [renamingDocument, setRenamingDocument] = useState<DocumentResource | null>(null);
    const [movingFolder, setMovingFolder] = useState<FolderResource | null>(null);
    const [renamingFolder, setRenamingFolder] = useState<FolderResource | null>(null);
    const [creatingFolder, setCreatingFolder] = useState(false);

    const searching = !!filters.search;
    const visibleFolders = searching ? [] : folders;
    const isEmpty = visibleFolders.length === 0 && documents.data.length === 0;

    // partial requests only refetch the documents + filters props (folders, the
    // tree and the project list are untouched by search/filter/page changes),
    // which keeps typing-while-searching fast.
    const updateFilters = (newFilters: Partial<TableFilters>, { partial = false } = {}) => {
        const merged: Record<string, unknown> = { ...filters, ...newFilters };

        Object.keys(merged).forEach((key) => {
            if (merged[key] === '' || merged[key] === undefined || merged[key] === null) {
                delete merged[key];
            }
        });

        router.get(window.location.pathname, merged as Record<string, string>, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            ...(partial && { only: ['documents', 'filters'] }),
            onStart: () => setIsSearching(true),
            onFinish: () => setIsSearching(false),
        });
    };

    useEffect(() => {
        const timeout = setTimeout(() => {
            if (search !== (filters.search?.toString() || '')) {
                updateFilters({ search, page: undefined }, { partial: true });
            }
        }, 250);
        return () => clearTimeout(timeout);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    // clicking the active column flips the direction; a new column starts ascending.
    const handleSort = (key: string) => {
        const current = filters.sort?.toString() || 'title';
        const direction = current === key && filters.direction !== 'desc' ? 'desc' : 'asc';
        updateFilters({ sort: key, direction, page: undefined }, { partial: true });
    };

    const openFolder = (uuid: string | null) => {
        router.get(
            baseUrl,
            uuid ? { folder: uuid } : {},
            { preserveState: true, preserveScroll: true },
        );
    };

    // drag and drop upload (wraps both views)
    const [dragging, setDragging] = useState(false);
    const dragDepth = useRef(0);

    const onDrop = (e: React.DragEvent) => {
        e.preventDefault();
        dragDepth.current = 0;
        setDragging(false);

        const file = e.dataTransfer.files?.[0];
        if (!file || !uploadTarget) return;

        router.post(
            uploadTarget,
            toFormData({ type: 'file', title: file.name, file, folder: currentFolder?.uuid ?? null }),
        );
    };

    return (
        <div
            className="relative min-h-full space-y-4"
            onDragEnter={(e) => {
                if (!uploadTarget || !e.dataTransfer.types.includes('Files')) return;
                dragDepth.current += 1;
                setDragging(true);
            }}
            onDragOver={(e) => uploadTarget && e.preventDefault()}
            onDragLeave={() => {
                dragDepth.current -= 1;
                if (dragDepth.current <= 0) setDragging(false);
            }}
            onDrop={onDrop}
        >
            {/* toolbar */}
            <div className="flex flex-wrap items-center gap-2">
                {createButton}

                {folderStoreUrl && (
                    <Button variant="outline" size="sm" onClick={() => setCreatingFolder(true)}>
                        <FolderPlus className="size-4" />
                        {t('documents:new_folder')}
                    </Button>
                )}

                <div className="relative min-w-[200px] max-w-md flex-1">
                    {isSearching ? (
                        <Loader2 className="absolute left-3 top-1/2 size-4 -translate-y-1/2 animate-spin text-muted-foreground" />
                    ) : (
                        <Search className="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    )}
                    <Input
                        placeholder={t('documents:search_placeholder')}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="pl-9 pr-9"
                    />
                    {search && (
                        <button
                            onClick={() => setSearch('')}
                            className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                            aria-label={t('common:close')}
                        >
                            <X className="size-4" />
                        </button>
                    )}
                </div>

                <Select
                    value={filters.type?.toString() || ''}
                    onValueChange={(value) => updateFilters({ type: value === 'all' ? '' : value, page: undefined }, { partial: true })}
                >
                    <SelectTrigger className="w-[140px]">
                        <SelectValue placeholder={t('documents:type')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('common:all')}</SelectItem>
                        {types.map((type) => (
                            <SelectItem key={type} value={type}>
                                {t(`documents:type_${type}`)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>

                <div className="ml-auto flex items-center gap-1">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={view}
                        onValueChange={(value) => value && setView(value as 'table' | 'grid')}
                    >
                        <ToggleGroupItem value="table" aria-label={t('documents:view_table')} title={t('documents:view_table')}>
                            <List className="size-4" />
                        </ToggleGroupItem>
                        <ToggleGroupItem value="grid" aria-label={t('documents:view_grid')} title={t('documents:view_grid')}>
                            <LayoutGrid className="size-4" />
                        </ToggleGroupItem>
                    </ToggleGroup>

                    <Link href="/dashboard/documents/trash">
                        <Button variant="ghost" size="sm" className="text-muted-foreground" title={t('documents:trash')}>
                            <Trash2 className="size-4" />
                            <span className="hidden xl:inline">{t('documents:trash')}</span>
                        </Button>
                    </Link>
                </div>
            </div>

            {/* breadcrumb while browsing, result count while searching */}
            {searching ? (
                <p className="text-sm text-muted-foreground">
                    {t('documents:results_for', { count: documents.total, query: filters.search })}
                </p>
            ) : (
                breadcrumb.length > 0 && (
                    <Breadcrumb>
                        <BreadcrumbList>
                            <BreadcrumbItem>
                                <button onClick={() => openFolder(null)} className="transition-colors hover:text-foreground">
                                    {rootLabel}
                                </button>
                            </BreadcrumbItem>
                            {breadcrumb.map((crumb, i) => (
                                <Fragment key={crumb.uuid}>
                                    <BreadcrumbSeparator />
                                    <BreadcrumbItem>
                                        {i === breadcrumb.length - 1 ? (
                                            <BreadcrumbPage>{crumb.name}</BreadcrumbPage>
                                        ) : (
                                            <button onClick={() => openFolder(crumb.uuid)} className="transition-colors hover:text-foreground">
                                                {crumb.name}
                                            </button>
                                        )}
                                    </BreadcrumbItem>
                                </Fragment>
                            ))}
                        </BreadcrumbList>
                    </Breadcrumb>
                )
            )}

            {/* listing */}
            <div className={cn('space-y-4', isSearching && 'pointer-events-none opacity-60 transition-opacity')}>
                {isEmpty ? (
                    <EmptyState searching={searching} query={filters.search?.toString()} />
                ) : view === 'table' ? (
                    <BrowserTable
                        documents={documents.data}
                        folders={visibleFolders}
                        filters={filters}
                        showLocation={showLocation}
                        searchQuery={filters.search?.toString() || null}
                        onSort={handleSort}
                        onOpenFolder={openFolder}
                        onRenameDocument={setRenamingDocument}
                        onMoveDocument={setMovingDocument}
                        onRenameFolder={setRenamingFolder}
                        onMoveFolder={setMovingFolder}
                    />
                ) : (
                    <DocumentsGrid
                        documents={documents.data}
                        folders={visibleFolders}
                        showLocation={showLocation}
                        searchQuery={filters.search?.toString() || null}
                        onOpenFolder={openFolder}
                        onRenameDocument={setRenamingDocument}
                        onMoveDocument={setMovingDocument}
                        onRenameFolder={setRenamingFolder}
                        onMoveFolder={setMovingFolder}
                    />
                )}

                {!isEmpty && documents.last_page > 1 && (
                    <TablePagination
                        currentPage={documents.current_page}
                        lastPage={documents.last_page}
                        from={documents.from}
                        to={documents.to}
                        total={documents.total}
                        onPageChange={(page) => updateFilters({ page }, { partial: true })}
                    />
                )}
            </div>

            {/* dialogs */}
            <FolderFormDialog
                open={creatingFolder}
                onOpenChange={setCreatingFolder}
                storeUrl={folderStoreUrl}
                parentUuid={currentFolder?.uuid ?? null}
            />
            <FolderFormDialog
                open={!!renamingFolder}
                onOpenChange={(open) => !open && setRenamingFolder(null)}
                folder={renamingFolder}
            />
            <DocumentRenameDialog
                document={renamingDocument}
                onOpenChange={(open) => !open && setRenamingDocument(null)}
            />
            <MoveToFolderDialog
                open={!!movingDocument}
                onOpenChange={(open) => !open && setMovingDocument(null)}
                folderTree={folderTree}
                document={movingDocument}
            />
            <MoveToFolderDialog
                open={!!movingFolder}
                onOpenChange={(open) => !open && setMovingFolder(null)}
                folderTree={folderTree}
                folder={movingFolder}
            />

            {dragging && (
                <div className="pointer-events-none absolute inset-0 z-10 flex flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-primary bg-accent">
                    <FileUp className="size-8 text-primary" />
                    <span className="text-sm font-medium text-primary">{t('documents:drop_to_upload')}</span>
                </div>
            )}
        </div>
    );
}

function EmptyState({ searching, query }: { searching: boolean; query?: string }) {
    return (
        <div className="flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed py-16 text-center">
            {searching ? (
                <>
                    <SearchX className="size-10 text-muted-foreground/60" />
                    <p className="text-sm font-medium">{t('documents:no_results', { query })}</p>
                </>
            ) : (
                <>
                    <FolderOpen className="size-10 text-muted-foreground/60" />
                    <div>
                        <p className="text-sm font-medium">{t('documents:empty')}</p>
                        <p className="mt-1 text-sm text-muted-foreground">{t('documents:empty_hint')}</p>
                    </div>
                </>
            )}
        </div>
    );
}
