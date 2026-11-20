import { PanelLeft } from "lucide-react";

import { DocumentTree } from "@/components/documents/document-tree";
import type { DocumentTreeNode } from "@/components/documents/types";
import { Button } from "@/components/ui/button";
import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet";

interface Props {
  nodes: DocumentTreeNode[];
  label?: string;
  // mobile sheet visibility, controlled by the page toolbar toggle.
  mobileOpen: boolean;
  onMobileOpenChange: (open: boolean) => void;
}

// the document tree panel: a fixed sidebar on desktop, a slide-in sheet on
// mobile. the toggle button lives in the page toolbar (DocumentTreeToggle).
export function DocumentTreePanel({
  nodes,
  label,
  mobileOpen,
  onMobileOpenChange,
}: Props) {
  return (
    <>
      <aside className="hidden w-64 shrink-0 overflow-y-auto border-r md:block">
        <DocumentTree nodes={nodes} label={label} />
      </aside>

      <Sheet open={mobileOpen} onOpenChange={onMobileOpenChange}>
        <SheetContent side="left" className="w-72 p-0 sm:max-w-xs">
          <SheetHeader className="border-b pb-3">
            <SheetTitle>{t("dashboard:documents")}</SheetTitle>
          </SheetHeader>
          <div
            className="overflow-y-auto"
            onClick={() => onMobileOpenChange(false)}
          >
            <DocumentTree nodes={nodes} label={label} />
          </div>
        </SheetContent>
      </Sheet>
    </>
  );
}

// toolbar button that opens the tree on mobile (hidden on desktop where the
// panel is always visible).
export function DocumentTreeToggle({ onClick }: { onClick: () => void }) {
  return (
    <Button
      variant="ghost"
      size="sm"
      className="md:hidden"
      onClick={onClick}
      title={t("documents:tree_toggle")}
    >
      <PanelLeft className="size-4" />
    </Button>
  );
}
