import type { Block, BlockNoteEditor, PartialBlock } from "@blocknote/core";
import { Link, router } from "@inertiajs/react";
import { ArrowLeft, Check, FileDown, Loader2 } from "lucide-react";
import { useCallback, useEffect, useState } from "react";

import { AdminLayout } from "@/components/admin/admin-layout";
import { DocumentVisibilityLabel } from "@/components/documents/document-access";
import { DocumentShareDialog } from "@/components/documents/document-share-dialog";
import {
  DocumentTreePanel,
  DocumentTreeToggle,
} from "@/components/documents/document-tree-panel";
import { exportBlockNoteToPdf } from "@/components/documents/export-pdf";
import type {
  DocumentResource,
  DocumentTreeNode,
  InvitableUser,
  ProjectClient,
} from "@/components/documents/types";
import { BlockEditor } from "@/components/nebula/block-editor/block-editor";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import type { BreadcrumbItem } from "@/types";

interface Props {
  document: DocumentResource;
  invitableUsers: InvitableUser[];
  projectClients: ProjectClient[];
  tree: DocumentTreeNode[];
}

type SaveState = "idle" | "dirty" | "saving" | "saved";

export default function EditDocument({
  document,
  invitableUsers,
  projectClients,
  tree,
}: Props) {
  const base = `/dashboard/documents/${document.uuid}`;
  const listUrl = document.project
    ? `/dashboard/projects/${document.project.uuid}/documents`
    : "/dashboard/documents";
  const treeLabel = document.project
    ? document.project.name
    : t("documents:tree_personal");

  const [treeOpen, setTreeOpen] = useState(false);
  const [title, setTitle] = useState(document.title);
  const [content, setContent] = useState<Block[] | null>(
    (document.content as Block[] | null) ?? null,
  );
  const [state, setState] = useState<SaveState>("idle");
  const [editor, setEditor] = useState<BlockNoteEditor | null>(null);

  const breadcrumbs: BreadcrumbItem[] = [
    { title: t("dashboard:dashboard"), href: "/dashboard" },
    { title: t("dashboard:documents"), href: "/dashboard/documents" },
    document.project
      ? { title: document.project.name, href: listUrl }
      : { title: t("documents:personal"), href: "/dashboard/documents" },
    { title: document.title, href: base },
  ];

  const save = useCallback(
    (data: { title: string; content: Block[] | null }) => {
      setState("saving");
      router.post(
        base,
        { title: data.title, content: data.content ?? [] },
        {
          preserveScroll: true,
          preserveState: true,
          onSuccess: () => setState("saved"),
          onError: () => setState("dirty"),
        },
      );
    },
    [base],
  );

  // debounced autosave: each change resets the timer; the closure sends latest values.
  useEffect(() => {
    if (state !== "dirty") return;
    const id = setTimeout(() => save({ title, content }), 1000);
    return () => clearTimeout(id);
  }, [state, title, content, save]);

  const markDirty = () => setState("dirty");

  return (
    <AdminLayout
      breadcrumbs={breadcrumbs}
      title={title || t("documents:untitled")}
      className="gap-0 p-0"
    >
      <div className="flex min-h-0 flex-1">
        <DocumentTreePanel
          nodes={tree}
          label={treeLabel}
          mobileOpen={treeOpen}
          onMobileOpenChange={setTreeOpen}
        />
        <div className="flex min-h-0 flex-1 flex-col">
          <div className="flex items-center gap-2 border-b px-3 py-2">
            <DocumentTreeToggle onClick={() => setTreeOpen(true)} />
            <Link href={listUrl}>
              <Button variant="ghost" size="sm">
                <ArrowLeft className="size-4" />
              </Button>
            </Link>
            <Input
              value={title}
              onChange={(e) => {
                setTitle(e.target.value);
                markDirty();
              }}
              placeholder={t("documents:untitled")}
              className="h-auto flex-1 border-0 bg-transparent px-1 text-lg font-semibold shadow-none focus-visible:ring-0"
            />
            <SaveIndicator state={state} />
            <DocumentVisibilityLabel document={document} className="hidden sm:inline-flex" />
            <DocumentShareDialog
              document={document}
              invitableUsers={invitableUsers}
              clients={projectClients}
            />
            <Button
              variant="ghost"
              size="sm"
              className="shrink-0"
              disabled={!editor}
              onClick={() => editor && exportBlockNoteToPdf(editor, title)}
            >
              <FileDown className="size-4" />
              <span className="hidden sm:inline">
                {t("documents:export_pdf")}
              </span>
            </Button>
          </div>

          <BlockEditor
            page
            toolbar
            initialContent={content as PartialBlock[] | null}
            onEditorReady={setEditor}
            onChange={(blocks) => {
              setContent(blocks);
              markDirty();
            }}
            className="min-h-0 flex-1"
          />
        </div>
      </div>
    </AdminLayout>
  );
}

function SaveIndicator({ state }: { state: SaveState }) {
  if (state === "saving") {
    return (
      <span className="flex shrink-0 items-center gap-1 text-xs text-muted-foreground">
        <Loader2 className="size-3.5 animate-spin" />
        {t("documents:saving")}
      </span>
    );
  }

  if (state === "saved" || state === "idle") {
    return (
      <span className="flex shrink-0 items-center gap-1 text-xs text-muted-foreground">
        <Check className="size-3.5" />
        {t("documents:saved")}
      </span>
    );
  }

  return (
    <span className="shrink-0 text-xs text-muted-foreground">
      {t("documents:unsaved")}
    </span>
  );
}
