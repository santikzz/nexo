import { createReactBlockSpec } from "@blocknote/react";
import { LinkPreviewCard } from "../link-preview/link-preview-card";

// document-editor block that unfurls a url into a youtube embed or opengraph card.
export const linkPreviewBlock = createReactBlockSpec(
  {
    type: "linkPreview",
    propSchema: {
      url: { default: "" },
    },
    content: "none",
  },
  {
    render: ({ block }) => (
      <div contentEditable={false} className="w-full">
        <LinkPreviewCard url={block.props.url} />
      </div>
    ),
  },
)();
