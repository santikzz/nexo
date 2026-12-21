import { router } from '@inertiajs/react';
import { format } from 'date-fns';
import { Plug, Unplug } from 'lucide-react';
import { useState } from 'react';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Button } from '@/components/ui/button';

import type { MetaConnection, MetaState } from './types';

interface Props {
    meta: MetaState;
    projectUuid: string;
}

// agency-wide meta grants: only admin.settings holders see this block
export function MetaConnections({ meta, projectUuid }: Props) {
    const [disconnecting, setDisconnecting] = useState<MetaConnection | null>(null);

    if (!meta.canConnect) return null;

    const connectHref = `/dashboard/marketing/meta/connect?project=${encodeURIComponent(projectUuid)}`;

    const disconnect = () => {
        if (!disconnecting) return;
        router.delete(`/dashboard/marketing/meta/${disconnecting.id}`, {
            preserveScroll: true,
        });
        setDisconnecting(null);
    };

    return (
        <div className="space-y-2 rounded-md border bg-muted/30 p-3 text-sm">
            {meta.connections.map((connection) => (
                <div key={connection.id} className="flex flex-wrap items-center justify-between gap-2">
                    <div className="text-muted-foreground">
                        {t('marketing:meta_connected_as', { name: connection.name ?? '?' })}
                        {' · '}
                        {t('marketing:meta_accounts_count', {
                            count: connection.accounts_count,
                        })}
                        {connection.token_expires_at && (
                            <>
                                {' · '}
                                {t('marketing:meta_expires', {
                                    date: format(new Date(connection.token_expires_at), 'dd/MM/yyyy'),
                                })}
                            </>
                        )}
                    </div>
                    <Button variant="ghost" size="sm" onClick={() => setDisconnecting(connection)}>
                        <Unplug className="size-4" />
                        {t('marketing:meta_disconnect')}
                    </Button>
                </div>
            ))}

            {!meta.configured ? (
                <p className="text-muted-foreground">{t('marketing:meta_not_configured')}</p>
            ) : (
                <Button variant="outline" size="sm" asChild>
                    <a href={connectHref}>
                        <Plug className="size-4" />
                        {meta.connections.length ? t('marketing:meta_reconnect') : t('marketing:meta_connect')}
                    </a>
                </Button>
            )}

            <ConfirmDeleteSimpleDialog
                open={disconnecting !== null}
                onOpenChange={(open) => !open && setDisconnecting(null)}
                onConfirm={disconnect}
                title={t('marketing:meta_disconnect_title')}
                description={t('marketing:meta_disconnect_description')}
            />
        </div>
    );
}
