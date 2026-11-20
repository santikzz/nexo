import { Node, mergeAttributes, type NodeConfig } from "@tiptap/core";
import {
  NodeViewWrapper,
  ReactNodeViewRenderer,
  type NodeViewProps,
} from "@tiptap/react";
import { LinkPreviewCard } from "../link-preview/link-preview-card";

function LinkPreviewView({ node }: NodeViewProps) {
  return (
    <NodeViewWrapper
      className="not-prose"
      data-link-preview
      contentEditable={false}
    >
      <LinkPreviewCard url={node.attrs.url} />
    </NodeViewWrapper>
  );
}

// block node that stores just a url and renders it as an unfurled preview. the url
// is persisted on a data attribute so saved html can be parsed back into the node.
export const LinkPreview = Node.create({
  name: "linkPreview",
  group: "block",
  atom: true,
  draggable: true,
  selectable: true,

  addAttributes() {
    return {
      url: {
        default: "",
        parseHTML: (el) => el.getAttribute("data-url") ?? "",
        renderHTML: (attrs) => ({ "data-url": attrs.url }),
      },
    };
  },

  parseHTML() {
    return [{ tag: "div[data-link-preview]" }];
  },

  renderHTML({ HTMLAttributes }) {
    return [
      "div",
      mergeAttributes(HTMLAttributes, { "data-link-preview": "" }),
    ];
  },

  // cast works around tiptap's recursive ParentConfig variance under strict mode.
  addNodeView: (() =>
    ReactNodeViewRenderer(
      LinkPreviewView,
    )) as unknown as NodeConfig["addNodeView"],
});
