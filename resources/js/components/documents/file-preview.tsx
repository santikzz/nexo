import { useQuery } from "@tanstack/react-query";
import { Download, FileText } from "lucide-react";
import { useState } from "react";

import { CODE_EXTENSIONS } from "@/components/documents/item-icon";
import type { Sheet } from "@/components/documents/office-files";
import { SheetPreview } from "@/components/documents/sheet-preview";
import type { DocumentResource } from "@/components/documents/types";
import { Markdown } from "@/components/nebula/markdown";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Spinner } from "@/components/ui/spinner";
import { cn } from "@/lib/utils";

// inline preview of an uploaded file. pdf and media play from the signed url.
// text and office files are fetched through the policy-checked download route
// (same origin, so no bucket cors) and rendered in the browser. read-only.

type MediaKind = "pdf" | "image" | "video" | "audio";
type FetchedKind = "markdown" | "text" | "docx" | "xlsx";

type LoadedFile =
  | { kind: "markdown" | "text"; text: string }
  | { kind: "docx"; data: ArrayBuffer }
  | { kind: "xlsx"; sheets: Sheet[] };

// parsing runs in the tab, so cap it to keep the page responsive
const MAX_PREVIEW_BYTES = 20 * 1024 * 1024;

const TEXT_EXTENSIONS = ["txt", "csv", "tsv", "log", ...CODE_EXTENSIONS];

const EMPTY_FRAME = "<!doctype html><html><head></head><body></body></html>";

// the mime type comes from the uploader's browser, so the extension decides
// first and a wrong guess only ends in the fallback card.
function previewKind(
  mime: string | null,
  name: string | null,
): MediaKind | FetchedKind | null {
  const extension = name?.split(".").pop()?.toLowerCase() ?? "";

  if (mime === "application/pdf" || extension === "pdf") return "pdf";
  if (extension === "docx") return "docx";
  if (extension === "xlsx") return "xlsx";
  if (extension === "md" || extension === "markdown") return "markdown";
  if (mime?.startsWith("image/")) return "image";
  if (mime?.startsWith("video/")) return "video";
  if (mime?.startsWith("audio/")) return "audio";
  if (mime?.startsWith("text/") || TEXT_EXTENSIONS.includes(extension))
    return "text";

  return null;
}

async function loadFile(
  url: string,
  kind: FetchedKind,
  signal: AbortSignal,
): Promise<LoadedFile> {
  const response = await fetch(url, { signal, credentials: "same-origin" });

  // an expired session redirects to the login page, which is not the file
  if (!response.ok || response.redirected) {
    throw new Error(`file request failed with status ${response.status}`);
  }

  const data = await response.arrayBuffer();

  if (kind === "docx") return { kind, data };

  if (kind === "xlsx") {
    const { readSheets } = await import("@/components/documents/office-files");
    return { kind, sheets: await readSheets(data) };
  }

  return { kind, text: new TextDecoder().decode(data) };
}

const formatSize = (bytes: number | null) => {
  if (!bytes) return "";
  const units = ["B", "KB", "MB", "GB"];
  let value = bytes;
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit++;
  }
  return `${value.toFixed(value < 10 && unit > 0 ? 1 : 0)} ${units[unit]}`;
};

export function FilePreview({ document }: { document: DocumentResource }) {
  const kind = previewKind(document.mime_type, document.file_name);

  if (kind === "pdf") {
    return (
      <iframe
        src={document.preview_url ?? ""}
        title={document.title}
        className="min-h-0 w-full flex-1 bg-muted"
      />
    );
  }

  if (kind === "image" || kind === "video" || kind === "audio") {
    return <MediaPreview document={document} kind={kind} />;
  }

  if (!kind) {
    return (
      <PreviewFallback
        document={document}
        message={t("documents:preview_unavailable")}
      />
    );
  }

  if ((document.size ?? 0) > MAX_PREVIEW_BYTES) {
    return (
      <PreviewFallback
        document={document}
        message={t("documents:preview_too_large")}
      />
    );
  }

  return <FetchedPreview document={document} kind={kind} />;
}

function MediaPreview({
  document,
  kind,
}: {
  document: DocumentResource;
  kind: "image" | "video" | "audio";
}) {
  const [failed, setFailed] = useState(false);
  const src = document.preview_url;

  if (failed || !src) {
    return (
      <PreviewFallback
        document={document}
        message={t("documents:preview_failed")}
      />
    );
  }

  const onError = () => setFailed(true);

  // the absolute box gives max-h-full a real height to resolve against
  return (
    <div className="relative min-h-0 flex-1 bg-muted">
      <div className="absolute inset-0 flex items-center justify-center p-6">
        {kind === "image" && (
          <img
            src={src}
            alt={document.title}
            onError={onError}
            className="max-h-full max-w-full object-contain"
          />
        )}
        {kind === "video" && (
          <video
            src={src}
            controls
            onError={onError}
            className="max-h-full max-w-full"
          />
        )}
        {kind === "audio" && (
          <audio
            src={src}
            controls
            onError={onError}
            className="w-full max-w-md"
          />
        )}
      </div>
    </div>
  );
}

function FetchedPreview({
  document,
  kind,
}: {
  document: DocumentResource;
  kind: FetchedKind;
}) {
  const [renderFailed, setRenderFailed] = useState(false);
  const file = useQuery({
    queryKey: ["document-file", document.uuid, kind],
    queryFn: ({ signal }) =>
      loadFile(`/dashboard/documents/${document.uuid}/download`, kind, signal),
    staleTime: Infinity,
    gcTime: 0,
    retry: false,
  });

  if (file.isPending) return <PreviewLoading />;

  if (file.isError || renderFailed) {
    return (
      <PreviewFallback
        document={document}
        message={t("documents:preview_failed")}
      />
    );
  }

  const loaded = file.data;

  if (loaded.kind === "docx") {
    return (
      <DocxFrame
        data={loaded.data}
        title={document.title}
        onError={() => setRenderFailed(true)}
      />
    );
  }

  if (loaded.kind === "xlsx") {
    return loaded.sheets.length > 0 ? (
      <SheetPreview sheets={loaded.sheets} />
    ) : (
      <PreviewFallback
        document={document}
        message={t("documents:sheet_empty")}
      />
    );
  }

  if (loaded.kind === "markdown") {
    return (
      <div className="min-h-0 flex-1 overflow-auto bg-background contain-size">
        <Markdown className="mx-auto max-w-3xl px-6 py-8">
          {loaded.text}
        </Markdown>
      </div>
    );
  }

  return (
    <pre className="min-h-0 flex-1 overflow-auto bg-background p-4 font-mono text-[13px] leading-relaxed contain-size">
      {loaded.text}
    </pre>
  );
}

function DocxFrame({
  data,
  title,
  onError,
}: {
  data: ArrayBuffer;
  title: string;
  onError: () => void;
}) {
  const [ready, setReady] = useState(false);

  const render = async (frame: HTMLIFrameElement) => {
    try {
      const { renderDocx } = await import(
        "@/components/documents/office-files"
      );
      await renderDocx(frame, data);
      setReady(true);
    } catch {
      onError();
    }
  };

  return (
    <div className="relative flex min-h-0 flex-1">
      {!ready && <PreviewLoading className="absolute inset-0 z-10" />}
      <iframe
        title={title}
        sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
        srcDoc={EMPTY_FRAME}
        onLoad={(event) => render(event.currentTarget)}
        className="min-h-0 w-full flex-1 bg-muted"
      />
    </div>
  );
}

function PreviewLoading({ className }: { className?: string }) {
  return (
    <div
      className={cn(
        "flex flex-1 items-center justify-center gap-2 bg-muted text-sm text-muted-foreground",
        className,
      )}
    >
      <Spinner />
      {t("documents:preview_loading")}
    </div>
  );
}

function PreviewFallback({
  document,
  message,
}: {
  document: DocumentResource;
  message: string;
}) {
  return (
    <div className="flex flex-1 items-center justify-center bg-muted p-6">
      <Card className="flex flex-col items-center justify-center gap-3 px-10 py-16 text-center">
        <FileText className="size-10 text-muted-foreground" />
        <div>
          <p className="font-medium">{document.file_name}</p>
          <p className="text-sm text-muted-foreground">
            {formatSize(document.size)}
          </p>
        </div>
        <p className="max-w-sm text-sm text-muted-foreground">{message}</p>
        <a href={`/dashboard/documents/${document.uuid}/download`}>
          <Button>
            <Download className="size-4" />
            {t("documents:download")}
          </Button>
        </a>
      </Card>
    </div>
  );
}
