import { router } from '@inertiajs/react';
import { useQueryClient } from '@tanstack/react-query';
import { formatDistanceToNow } from 'date-fns';
import { CloudOff, MoreVertical, RefreshCw, Unplug } from 'lucide-react';
import { useState } from 'react';
import toast from 'react-hot-toast';

import { ConfirmDeleteSimpleDialog } from '@/components/nebula/confirm-delete-simple';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

import type { GoogleConnection } from './types';

interface Props {
    connection: GoogleConnection | null;
}

export function GoogleConnectCard({ connection }: Props) {
    const [syncing, setSyncing] = useState(false);
    const [disconnectOpen, setDisconnectOpen] = useState(false);
    const queryClient = useQueryClient();

    if (!connection) {
        return (
            <Button variant="outline" size="sm" asChild>
                <a href="/dashboard/calendar/google/connect">
                    <img src="https://www.google.com/favicon.ico" alt="" className="size-4" />
                    {t('calendar:google_connect')}
                </a>
            </Button>
        );
    }

    // sync runs on the queue; reload connection props then refetch the events
    // query so the grid updates without a manual page refresh.
    const syncNow = () => {
        setSyncing(true);
        router.post(
            '/dashboard/calendar/google/sync',
            {},
            {
                preserveScroll: true,
                preserveState: true,
                only: ['googleConnection'],
                onSuccess: () => {
                    setTimeout(() => queryClient.invalidateQueries({ queryKey: ['calendar-events'] }), 1500);
                    toast.success(t('calendar:google_sync_started'));
                },
                onFinish: () => setSyncing(false),
            },
        );
    };

    const disconnect = () =>
        router.delete('/dashboard/calendar/google', {
            preserveScroll: true,
            onSuccess: () => queryClient.invalidateQueries({ queryKey: ['calendar-events'] }),
        });

    if (connection.status === 'revoked') {
        return (
            <div className="flex items-center gap-2">
                <Badge variant="destructive" className="gap-1">
                    <CloudOff className="size-3" />
                    {t('calendar:google_revoked')}
                </Badge>
                <Button variant="outline" size="sm" asChild>
                    <a href="/dashboard/calendar/google/connect">{t('calendar:google_reconnect')}</a>
                </Button>
            </div>
        );
    }

    return (
        <div className="flex items-center gap-1">
            <Button variant="outline" size="sm" onClick={syncNow} disabled={syncing}>
                <RefreshCw className={syncing ? 'size-4 animate-spin' : 'size-4'} />
                <span className="hidden sm:inline">{t('calendar:google_sync_now')}</span>
            </Button>

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="icon" className="size-8">
                        <MoreVertical className="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <div className="px-2 py-1.5 text-xs text-muted-foreground">
                        {t('calendar:google_connected_as', { email: connection.email ?? '' })}
                        {connection.last_synced_at && (
                            <div className="mt-0.5">
                                {t('calendar:google_last_synced', {
                                    time: formatDistanceToNow(new Date(connection.last_synced_at), { addSuffix: true }),
                                })}
                            </div>
                        )}
                    </div>
                    <DropdownMenuItem
                        // variant="destructive"
                        onSelect={(e) => {
                            e.preventDefault();
                            setDisconnectOpen(true);
                        }}
                    >
                        <Unplug className="size-4" />
                        {t('calendar:google_disconnect')}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <ConfirmDeleteSimpleDialog
                open={disconnectOpen}
                onOpenChange={setDisconnectOpen}
                onConfirm={disconnect}
                title={t('calendar:google_disconnect_title')}
                description={t('calendar:google_disconnect_description')}
            />
        </div>
    );
}
