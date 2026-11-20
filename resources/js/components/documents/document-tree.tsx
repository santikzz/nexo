import { Link } from "@inertiajs/react";
import { ChevronRight, File, FileText, Folder, FolderOpen } from "lucide-react";
import { useState } from "react";

import type { DocumentTreeNode } from "@/components/documents/types";
import { cn } from "@/lib/utils";

interface Props {
  nodes: DocumentTreeNode[];
  // optional label shown above the tree (project or "personal").
  label?: string;
}

// google-docs-style folder + document tree. all folders are expanded by
// default; clicking a folder row toggles it, clicking a document navigates.
export function DocumentTree({ nodes, label }: Props) {
  return (
    <nav className="space-y-0.5 p-2 text-sm">
      {label && (
        <p className="px-2 pb-1 text-xs font-medium uppercase tracking-wide text-muted-foreground">
          {label}
        </p>
      )}
      {nodes.length === 0 ? (
        <p className="px-2 py-1 text-xs text-muted-foreground">
          {t("documents:tree_empty")}
        </p>
      ) : (
        nodes.map((node) => <TreeNode key={node.uuid} node={node} depth={0} />)
      )}
    </nav>
  );
}

function TreeNode({ node, depth }: { node: DocumentTreeNode; depth: number }) {
  const [open, setOpen] = useState(true);
  const indent = { paddingLeft: `${depth * 12 + 8}px` };

  if (node.type === "folder") {
    const FolderIcon = open ? FolderOpen : Folder;

    return (
      <div>
        <button
          type="button"
          onClick={() => setOpen((value) => !value)}
          style={indent}
          className="flex w-full items-center gap-1.5 rounded-md py-1.5 pr-2 text-left transition-colors hover:bg-accent"
        >
          <ChevronRight
            className={cn(
              "size-3.5 shrink-0 text-muted-foreground transition-transform",
              open && "rotate-90",
            )}
          />
          <FolderIcon className="size-4 shrink-0 text-orange-400" />
          <span className="truncate">{node.name}</span>
        </button>
        {open && node.children.length > 0 && (
          <div className="space-y-0.5">
            {node.children.map((child) => (
              <TreeNode key={child.uuid} node={child} depth={depth + 1} />
            ))}
          </div>
        )}
      </div>
    );
  }

  const DocIcon = node.doc_type === "rich" ? FileText : File;

  return (
    <Link
      href={`/dashboard/documents/${node.uuid}`}
      style={indent}
      className={cn(
        "flex items-center gap-1.5 rounded-md py-1.5 pr-2 transition-colors hover:bg-accent",
        node.is_active && "bg-accent font-medium text-accent-foreground",
      )}
    >
      <span className="size-3.5 shrink-0" />
      <DocIcon
        className={cn(
          "size-4 shrink-0",
          node.doc_type === "rich" ? "text-blue-400" : "text-muted-foreground",
        )}
      />
      <span className="truncate">{node.name}</span>
    </Link>
  );
}
