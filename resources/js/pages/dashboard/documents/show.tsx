import type { BlockNoteEditor, PartialBlock } from "@blocknote/core";
import { Link } from "@inertiajs/react";
import {
  ArrowLeft,
  Download,
  ExternalLink,
  FileDown,
  SquarePen,
} from "lucide-react";
import { useState } from "react";

import { AdminLayout } from "@/components/admin/admin-layout";
import { DocumentVisibilityLabel } from "@/components/documents/document-access";
import { DocumentShareDialog } from "@/components/documents/document-share-dialog";
import {
  DocumentTreePanel,
  DocumentTreeToggle,
} from "@/components/documents/document-tree-panel";
import { exportBlockNoteToPdf } from "@/components/documents/export-pdf";
import { FilePreview } from "@/components/documents/file-preview";
import type {
  DocumentResource,
  DocumentTreeNode,
  InvitableUser,
  ProjectClient,
} from "@/components/documents/types";
import { BlockEditor } from "@/components/nebula/block-editor/block-editor";
import { Button } from "@/components/ui/button";
import type { BreadcrumbItem } from "@/types";

interface Props {
  document: DocumentResource;
  invitableUsers: InvitableUser[];
  projectClients: ProjectClient[];
  tree: DocumentTreeNode[];
}

export default function ShowDocument({
  document,
  invitableUsers,
  projectClients,
  tree,
}: Props) {
  const base = `/dashboard/documents/${document.uuid}`;
  const listUrl = document.project
    ? `/dashboard/projects/${document.project.uuid}/documents`
    : "/dashboard/documents";
  const [editor, setEditor] = useState<BlockNoteEditor | null>(null);
  const [treeOpen, setTreeOpen] = useState(false);

  const showTree = document.type === "rich";
  const treeLabel = document.project
    ? document.project.name
    : t("documents:tree_personal");

  const breadcrumbs: BreadcrumbItem[] = [
    { title: t("dashboard:dashboard"), href: "/dashboard" },
    { title: t("dashboard:documents"), href: "/dashboard/documents" },
    document.project
      ? { title: document.project.name, href: listUrl }
      : { title: t("documents:personal"), href: "/dashboard/documents" },
  ];

  return (
    <AdminLayout
      breadcrumbs={breadcrumbs}
      title={document.title}
      className="gap-0 p-0"
    >
      <div className="flex min-h-0 flex-1">
        {showTree && (
          <DocumentTreePanel
            nodes={tree}
            label={treeLabel}
            mobileOpen={treeOpen}
            onMobileOpenChange={setTreeOpen}
          />
        )}
        <div className="flex min-h-0 flex-1 flex-col">
          <div className="flex items-center gap-2 border-b px-3 py-2">
            {showTree && (
              <DocumentTreeToggle onClick={() => setTreeOpen(true)} />
            )}
            <Link href={listUrl}>
              <Button variant="ghost" size="sm">
                <ArrowLeft className="size-4" />
              </Button>
            </Link>
            <h1 className="min-w-0 flex-1 truncate text-lg font-semibold">
              {document.title}
            </h1>
            <DocumentVisibilityLabel document={document} />
            <DocumentShareDialog
              document={document}
              invitableUsers={invitableUsers}
              clients={projectClients}
            />
            {document.type === "file" && (
              <>
                <a
                  href={document.preview_url ?? ""}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  <Button variant="ghost" size="sm">
                    <ExternalLink className="size-4" />
                    <span className="hidden sm:inline">
                      {t("documents:open_new_tab")}
                    </span>
                  </Button>
                </a>
                <a href={document.download_url ?? `${base}/download`}>
                  <Button variant="ghost" size="sm">
                    <Download className="size-4" />
                    <span className="hidden sm:inline">
                      {t("documents:download")}
                    </span>
                  </Button>
                </a>
              </>
            )}
            {document.type === "rich" && (
              <Button
                variant="ghost"
                size="sm"
                disabled={!editor}
                onClick={() =>
                  editor && exportBlockNoteToPdf(editor, document.title)
                }
              >
                <FileDown className="size-4" />
                <span className="hidden sm:inline">
                  {t("documents:export_pdf")}
                </span>
              </Button>
            )}
            {document.type === "rich" && document.can.edit && (
              <Link href={`${base}/edit`}>
                <Button size="sm">
                  <SquarePen className="size-4" />
                  {t("common:edit")}
                </Button>
              </Link>
            )}
          </div>

          {document.type === "rich" ? (
            <BlockEditor
              page
              editable={false}
              initialContent={document.content as PartialBlock[] | null}
              onEditorReady={setEditor}
              className="min-h-0 flex-1"
            />
          ) : (
            <FilePreview document={document} />
          )}
        </div>
      </div>
    </AdminLayout>
  );
}
