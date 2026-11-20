import { AdminLayout } from '@/components/admin/admin-layout';
import { DocumentCreateDialog } from '@/components/documents/document-create-dialog';
import { DocumentsBrowser } from '@/components/documents/documents-browser';
import type {
    DocumentResource,
    FolderBreadcrumbEntry,
    FolderResource,
    FolderTreeNode,
} from '@/components/documents/types';
import type { BreadcrumbItem } from '@/types';
import type { PaginatedData, TableFilters } from '@/types/pagination';

interface Props {
    project: { uuid: string; name: string };
    documents: PaginatedData<DocumentResource>;
    folders: FolderResource[];
    folderTree: FolderTreeNode[];
    currentFolder: FolderResource | null;
    breadcrumb: FolderBreadcrumbEntry[];
    filters: TableFilters;
    types: string[];
    canCreate: boolean;
}

export default function ProjectDocumentsIndex({
    project,
    documents,
    folders,
    folderTree,
    currentFolder,
    breadcrumb,
    filters,
    types,
    canCreate,
}: Props) {
    
    const base = `/dashboard/projects/${project.uuid}/documents`;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard:dashboard'), href: '/dashboard' },
        { title: t('dashboard:documents'), href: '/dashboard/documents' },
        { title: project.name, href: base },
    ];

    return (
        <AdminLayout breadcrumbs={breadcrumbs} title={`${project.name} - ${t('dashboard:documents')}`}>
            <DocumentsBrowser
                documents={documents}
                folders={folders}
                folderTree={folderTree}
                currentFolder={currentFolder}
                breadcrumb={breadcrumb}
                filters={filters}
                types={types}
                baseUrl={base}
                rootLabel={project.name}
                createButton={canCreate ? <DocumentCreateDialog project={project} folder={currentFolder} /> : null}
                uploadTarget={canCreate ? base : undefined}
                folderStoreUrl={canCreate ? `/dashboard/projects/${project.uuid}/folders` : undefined}
            />
        </AdminLayout>
    );
}
