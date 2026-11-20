import { AppNotification, SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { useEffect } from 'react';

interface RecentResponse {
    unread: number;
    data: AppNotification[];
}

const QUERY_KEY = ['notifications', 'recent'];

export function useNotifications() {
    const { auth, unreadNotifications } = usePage<SharedData>().props;
    const queryClient = useQueryClient();

    const query = useQuery<RecentResponse>({
        queryKey: QUERY_KEY,
        queryFn: async () => (await axios.get('/dashboard/notifications/recent')).data,
        initialData: { unread: unreadNotifications, data: [] },
    });

    // live updates: laravel broadcasts new notifications on the user's private channel.
    useEffect(() => {
        if (!auth.user?.id) return;

        const channel = window.Echo.private(`App.Models.User.${auth.user.id}`);
        channel.notification(() => queryClient.invalidateQueries({ queryKey: QUERY_KEY }));

        return () => {
            window.Echo.leave(`App.Models.User.${auth.user.id}`);
        };
    }, [auth.user?.id, queryClient]);

    // optimistic cache updates keep the dropdown snappy; the follow-up invalidate
    // re-syncs with the server in the background.
    const patchCache = (updater: (old: RecentResponse) => RecentResponse) => {
        queryClient.setQueryData<RecentResponse>(QUERY_KEY, (old) =>
            old ? updater(old) : old,
        );
    };

    const refresh = () => queryClient.invalidateQueries({ queryKey: QUERY_KEY });

    const markRead = async (id: string) => {
        patchCache((old) => ({
            unread: Math.max(0, old.unread - 1),
            data: old.data.map((n) => (n.id === id ? { ...n, read_at: new Date().toISOString() } : n)),
        }));
        await axios.post(`/dashboard/notifications/${id}/read`);
        refresh();
    };

    const markAllRead = async () => {
        patchCache((old) => ({
            unread: 0,
            data: old.data.map((n) => ({ ...n, read_at: n.read_at ?? new Date().toISOString() })),
        }));
        await axios.post('/dashboard/notifications/read-all');
        refresh();
    };

    const remove = async (id: string) => {
        patchCache((old) => {
            const target = old.data.find((n) => n.id === id);
            return {
                unread: target && !target.read_at ? Math.max(0, old.unread - 1) : old.unread,
                data: old.data.filter((n) => n.id !== id),
            };
        });
        await axios.delete(`/dashboard/notifications/${id}`);
        refresh();
    };

    return {
        unread: query.data?.unread ?? 0,
        notifications: query.data?.data ?? [],
        markRead,
        markAllRead,
        remove,
        refresh,
    };
}
