import {
    File,
    FileArchive,
    FileAudio,
    FileCode,
    FileImage,
    FileSpreadsheet,
    FileText,
    FileVideo,
    Folder,
    type LucideIcon,
} from 'lucide-react';

import type { DocumentResource } from '@/components/documents/types';
import { cn } from '@/lib/utils';

// drive-like colored icons shared by the table and grid views so folders,
// written documents and each uploaded file kind are recognizable at a glance.

export const CODE_EXTENSIONS = ['js', 'jsx', 'ts', 'tsx', 'php', 'py', 'rb', 'go', 'rs', 'java', 'json', 'html', 'css', 'sql', 'sh', 'yml', 'yaml', 'xml'];
const ARCHIVE_EXTENSIONS = ['zip', 'rar', '7z', 'tar', 'gz'];
const SPREADSHEET_EXTENSIONS = ['xls', 'xlsx', 'csv', 'ods'];
const PRESENTATION_EXTENSIONS = ['ppt', 'pptx', 'odp'];

function fileGlyph(mime: string | null, name: string | null): [LucideIcon, string] {
    const extension = name?.split('.').pop()?.toLowerCase() ?? '';

    if (mime?.includes('pdf') || extension === 'pdf') return [FileText, 'text-red-400'];
    if (mime?.startsWith('image/')) return [FileImage, 'text-purple-400'];
    if (mime?.startsWith('video/')) return [FileVideo, 'text-pink-400'];
    if (mime?.startsWith('audio/')) return [FileAudio, 'text-cyan-400'];
    if (SPREADSHEET_EXTENSIONS.includes(extension) || mime?.includes('spreadsheet')) return [FileSpreadsheet, 'text-emerald-400'];
    if (PRESENTATION_EXTENSIONS.includes(extension) || mime?.includes('presentation')) return [FileText, 'text-orange-400'];
    if (extension === 'doc' || extension === 'docx' || mime?.includes('word')) return [FileText, 'text-blue-400'];
    if (ARCHIVE_EXTENSIONS.includes(extension)) return [FileArchive, 'text-amber-400'];
    if (CODE_EXTENSIONS.includes(extension)) return [FileCode, 'text-slate-400'];
    if (mime?.startsWith('text/') || extension === 'md' || extension === 'txt') return [FileText, 'text-muted-foreground'];

    return [File, 'text-muted-foreground'];
}

export function DocumentItemIcon({
    document,
    className,
}: {
    document: Pick<DocumentResource, 'type' | 'mime_type' | 'file_name'>;
    className?: string;
}) {
    if (document.type === 'rich') {
        return <FileText className={cn('shrink-0 text-blue-400', className)} />;
    }

    const [Icon, color] = fileGlyph(document.mime_type, document.file_name);

    return <Icon className={cn('shrink-0', color, className)} />;
}

export function FolderItemIcon({ className }: { className?: string }) {
    return <Folder className={cn('shrink-0 fill-orange-400 text-orange-400', className)} />;
}
