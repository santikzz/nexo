import { Link } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import { File, FileText } from 'lucide-react';

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

export interface RecentDocument {
    uuid: string;
    title: string;
    type: string;
    project: { name: string; color: string } | null;
    updated_at: string;
}

export function RecentDocuments({ documents }: { documents: RecentDocument[] }) {
    return (
        <Card className="flex h-full flex-col gap-0 p-0">
            <CardHeader className="border-b p-5">
                <CardTitle>{t('home:recent_documents')}</CardTitle>
                <CardDescription>{t('home:recent_documents_hint')}</CardDescription>
            </CardHeader>
            <CardContent className="flex h-72 flex-col overflow-y-auto p-0">
                {documents.length === 0 ? (
                    <div className="flex flex-1 items-center justify-center text-sm text-muted-foreground">
                        {t('home:no_documents')}
                    </div>
                ) : (
                    <ul className="divide-y">
                        {documents.map((document) => {
                            const Icon = document.type === 'file' ? File : FileText;

                            return (
                                <li key={document.uuid}>
                                    <Link
                                        href={`/dashboard/documents/${document.uuid}`}
                                        className="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-muted"
                                    >
                                        <Icon className="size-4 shrink-0 text-muted-foreground" />
                                        <span className="min-w-0 flex-1 truncate text-sm font-medium">{document.title}</span>
                                        {document.project && (
                                            <span className="flex shrink-0 items-center gap-1.5 text-xs text-muted-foreground">
                                                <span className="size-2 rounded-full" style={{ backgroundColor: document.project.color }} />
                                                {document.project.name}
                                            </span>
                                        )}
                                        <span className="shrink-0 text-xs whitespace-nowrap text-muted-foreground">
                                            {formatDistanceToNow(new Date(document.updated_at), { addSuffix: true })}
                                        </span>
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}
