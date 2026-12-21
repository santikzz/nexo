import { Link } from '@inertiajs/react';
import { BellRing, Plus } from 'lucide-react';
import { useState } from 'react';

import { NotifyClientDialog, type ProjectClient } from '@/components/notify-client-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

import { PublicationItem } from './publication-item';
import { RejectDialog } from './review-dialog';
import type { Publication, PublicationStatus } from './types';

const FILTERS = ['all', 'pending_approval', 'scheduled', 'published', 'failed'] as const;
type Filter = (typeof FILTERS)[number];

// a filter groups the states a person cares about together
const MATCHES: Record<Exclude<Filter, 'all'>, PublicationStatus[]> = {
    pending_approval: ['pending_approval', 'rejected'],
    scheduled: ['scheduled', 'publishing'],
    published: ['published'],
    failed: ['failed'],
};

interface Props {
    projectUuid: string;
    publications: Publication[];
    canManage: boolean;
    canApprove: boolean;
    canPublish: boolean;
    clients?: ProjectClient[];
}

export function PublicationsCard({ projectUuid, publications, canManage, canApprove, canPublish, clients = [] }: Props) {
    const pending = publications.filter((publication) => publication.status === 'pending_approval').length;
    // a client opening the tab lands on what waits for them
    const [filter, setFilter] = useState<Filter>(!canManage && pending > 0 ? 'pending_approval' : 'all');
    const [rejecting, setRejecting] = useState<string | null>(null);
    const [notifying, setNotifying] = useState(false);
    const [message, setMessage] = useState('');
    const base = `/dashboard/projects/${projectUuid}/marketing`;

    const openNotify = () => {
        setMessage(t('marketing:notify_client_default', { url: `${window.location.origin}${base}?tab=publish` }));
        setNotifying(true);
    };

    const rows = filter === 'all' ? publications : publications.filter((publication) => MATCHES[filter].includes(publication.status));

    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-4 space-y-0">
                <div className="space-y-1.5">
                    <CardTitle>{t('marketing:publications_title')}</CardTitle>
                    <CardDescription>{t('marketing:publications_description')}</CardDescription>
                </div>
                {canManage && (
                    <div className="flex shrink-0 gap-2">
                        <Button size="sm" variant="outline" onClick={openNotify}>
                            <BellRing className="size-4" />
                            {t('common:notify_client')}
                        </Button>
                        <Button size="sm" asChild={canPublish} disabled={!canPublish}>
                            {canPublish ? (
                                <Link href={`${base}/publications/create`}>
                                    <Plus className="size-4" />
                                    {t('marketing:publication_new')}
                                </Link>
                            ) : (
                                <span>
                                    <Plus className="size-4" />
                                    {t('marketing:publication_new')}
                                </span>
                            )}
                        </Button>
                    </div>
                )}
            </CardHeader>
            <CardContent className="space-y-4">
                {canManage && !canPublish && <p className="text-sm text-muted-foreground">{t('marketing:publication_needs_account')}</p>}

                <ToggleGroup type="single" variant="outline" value={filter} onValueChange={(value) => value && setFilter(value as Filter)}>
                    {FILTERS.map((value) => (
                        <ToggleGroupItem key={value} value={value} className="px-3 text-xs">
                            {t(`marketing:publications_filter_${value}`)}
                            {value === 'pending_approval' && pending > 0 && <span className="ml-1 tabular-nums">({pending})</span>}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>

                {rows.length === 0 ? (
                    <p className="rounded-md border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                        {t('marketing:publications_empty')}
                    </p>
                ) : (
                    <ul className="divide-y rounded-md border">
                        {rows.map((publication) => (
                            <PublicationItem
                                key={publication.uuid}
                                publication={publication}
                                base={base}
                                canManage={canManage}
                                canApprove={canApprove}
                                onReject={setRejecting}
                            />
                        ))}
                    </ul>
                )}

                <RejectDialog url={rejecting} onClose={() => setRejecting(null)} />
            </CardContent>
            {canManage && notifying && (
                <NotifyClientDialog
                    open
                    onOpenChange={setNotifying}
                    sendUrl={`${base}/notify-clients`}
                    clients={clients}
                    message={message}
                    onMessageChange={setMessage}
                />
            )}
        </Card>
    );
}
