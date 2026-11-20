import type { PartialBlock } from '@blocknote/core';
import { Head } from '@inertiajs/react';
import { Download, ExternalLink, FileText } from 'lucide-react';

import { ThemeToggle } from '@/components/theme-toggle';
import { BlockEditor } from '@/components/nebula/block-editor/block-editor';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';

interface PublicDocument {
    title: string;
    type: 'rich' | 'file';
    content: unknown[] | null;
    preview_url: string | null;
    download_url: string | null;
    file_name: string | null;
    mime_type: string | null;
    size: number | null;
    creator: string | null;
    updated_at: string;
}

interface Props {
    document: PublicDocument;
}

const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });

const formatSize = (bytes: number | null) => {
    if (!bytes) return '';
    const units = ['B', 'KB', 'MB', 'GB'];
    let value = bytes;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    return `${value.toFixed(value < 10 && unit > 0 ? 1 : 0)} ${units[unit]}`;
};

export default function PublicDocument({ document }: Props) {
    const isPdf = document.mime_type === 'application/pdf';

    return (
        <div className="flex min-h-svh flex-col bg-muted">
            <Head title={document.title} />

            <header className="border-b bg-background">
                <div className="mx-auto flex w-full max-w-3xl items-center gap-3 px-4 py-3">
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate text-lg font-semibold">{document.title}</h1>
                        <p className="truncate text-xs text-muted-foreground">
                            {document.creator && <span>{t('documents:shared_by', { name: document.creator })} - </span>}
                            {t('documents:last_edited', { date: formatDate(document.updated_at) })}
                        </p>
                    </div>
                    {document.type === 'file' && document.preview_url && (
                        <a href={document.preview_url} target="_blank" rel="noopener noreferrer">
                            <Button variant="ghost" size="sm">
                                <ExternalLink className="size-4" />
                                <span className="hidden sm:inline">{t('documents:open_new_tab')}</span>
                            </Button>
                        </a>
                    )}
                    <ThemeToggle />
                </div>
            </header>

            {document.type === 'rich' ? (
                <BlockEditor page editable={false} initialContent={document.content as PartialBlock[] | null} className="min-h-0 flex-1" />
            ) : isPdf ? (
                <iframe src={document.preview_url ?? ''} title={document.title} className="min-h-0 w-full flex-1" />
            ) : (
                <div className="flex flex-1 items-center justify-center p-6">
                    <Card className="flex flex-col items-center justify-center gap-3 px-10 py-16 text-center">
                        <FileText className="size-10 text-muted-foreground" />
                        <div>
                            <p className="font-medium">{document.file_name}</p>
                            <p className="text-sm text-muted-foreground">{formatSize(document.size)}</p>
                        </div>
                        {document.download_url && (
                            <a href={document.download_url}>
                                <Button>
                                    <Download className="size-4" />
                                    {t('documents:download')}
                                </Button>
                            </a>
                        )}
                    </Card>
                </div>
            )}
        </div>
    );
}
