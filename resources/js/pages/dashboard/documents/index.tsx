import { AdminLayout } from '@/components/admin/admin-layout';
import { DocumentCreateDialog } from '@/components/documents/document-create-dialog';
import { DocumentsBrowser } from '@/components/documents/documents-browser';
import type {
    DocumentProjectOption,
    DocumentResource,
    FolderBreadcrumbEntry,
    FolderResource,
    FolderTreeNode,
} from '@/components/documents/types';
import type { BreadcrumbItem } from '@/types';
import type { PaginatedData, TableFilters } from '@/types/pagination';

interface Props {
    documents: PaginatedData<DocumentResource>;
    folders: FolderResource[];
    folderTree: FolderTreeNode[];
    currentFolder: FolderResource | null;
    breadcrumb: FolderBreadcrumbEntry[];
    filters: TableFilters;
    types: string[];
    projects: DocumentProjectOption[];
}

export default function GlobalDocumentsIndex({
    documents,
    folders,
    folderTree,
    currentFolder,
    breadcrumb,
    filters,
    types,
    projects
}: Props) {

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:documents'), href: '/dashboard/documents' },
    ];

    // uploads inside a project folder go to that project; personal otherwise.
    const uploadTarget = currentFolder?.project
        ? `/dashboard/projects/${currentFolder.project.uuid}/documents`
        : '/dashboard/documents';

    // new folders inside a project folder belong to that project too.
    const folderStoreUrl = currentFolder?.project
        ? `/dashboard/projects/${currentFolder.project.uuid}/folders`
        : '/dashboard/folders';

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={t('dashboard:documents')}>
            <DocumentsBrowser
                documents={documents}
                folders={folders}
                folderTree={folderTree}
                currentFolder={currentFolder}
                breadcrumb={breadcrumb}
                filters={filters}
                types={types}
                baseUrl="/dashboard/documents"
                rootLabel={t('dashboard:documents')}
                showLocation
                createButton={<DocumentCreateDialog projects={projects} folder={currentFolder} />}
                uploadTarget={uploadTarget}
                folderStoreUrl={folderStoreUrl}
            />
        </AdminLayout>
    );
}
