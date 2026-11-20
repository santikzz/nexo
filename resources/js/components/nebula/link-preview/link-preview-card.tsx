import { cn } from "@/lib/utils";
import { useQuery } from "@tanstack/react-query";
import axios from "axios";
import { ExternalLink } from "lucide-react";

export interface LinkPreview {
  type: "link" | "video";
  url: string;
  title?: string | null;
  description?: string | null;
  image?: string | null;
  siteName?: string | null;
  embedUrl?: string | null;
}

async function fetchPreview(url: string): Promise<LinkPreview> {
  const { data } = await axios.get("/dashboard/link-preview", {
    params: { url },
  });
  return data;
}

// renders a rich unfurl for a url: a playable iframe for video links, an
// opengraph card otherwise. falls back to a plain link while loading or on error.
export function LinkPreviewCard({
  url,
  className,
}: {
  url: string;
  className?: string;
}) {
  const { data, isLoading, isError } = useQuery({
    queryKey: ["link-preview", url],
    queryFn: () => fetchPreview(url),
    staleTime: 1000 * 60 * 60,
    retry: false,
    enabled: !!url,
  });

  if (isLoading) {
    return (
      <div
        className={cn(
          "my-2 h-24 w-full animate-pulse rounded-lg border bg-muted",
          className,
        )}
      />
    );
  }

  if (isError || !data) {
    return (
      <a
        href={url}
        target="_blank"
        rel="noopener noreferrer"
        className={cn(
          "my-2 inline-flex items-center gap-1 break-all text-primary underline",
          className,
        )}
      >
        {url}
        <ExternalLink className="size-3.5 shrink-0" />
      </a>
    );
  }

  if (data.type === "video" && data.embedUrl) {
    return (
      <div className={cn("my-2 overflow-hidden rounded-lg border", className)}>
        <div className="relative aspect-video w-full">
          <iframe
            src={data.embedUrl}
            title={data.title ?? "video"}
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
            allowFullScreen
            className="absolute inset-0 size-full"
          />
        </div>
      </div>
    );
  }

  return (
    <a
      href={data.url}
      target="_blank"
      rel="noopener noreferrer"
      className={cn(
        "my-2 flex max-w-xl overflow-hidden rounded-lg border bg-card no-underline transition-colors hover:bg-accent",
        className,
      )}
    >
      {data.image && (
        <img
          src={data.image}
          alt=""
          loading="lazy"
          className="w-32 shrink-0 self-stretch object-cover"
        />
      )}
      <div className="flex min-w-0 flex-col justify-center gap-1 p-3">
        {data.siteName && (
          <span className="truncate text-xs text-muted-foreground">
            {data.siteName}
          </span>
        )}
        <span className="line-clamp-2 text-sm font-medium leading-snug">
          {data.title ?? data.url}
        </span>
        {data.description && (
          <span className="line-clamp-2 text-xs text-muted-foreground">
            {data.description}
          </span>
        )}
      </div>
    </a>
  );
}
