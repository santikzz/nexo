<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;

class NotificationController extends Controller
{
    // full paginated list page
    public function index(Request $request)
    {
        $notifications = $request->user()
            ->notifications()
            ->paginate(20)
            ->through(fn (DatabaseNotification $n) => $this->present($n));

        return Inertia::render('notifications', [
            'notifications' => $notifications,
        ]);
    }

    // json for the header bell: latest few plus the unread count
    public function recent(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'data' => $user->notifications()
                ->limit(10)
                ->get()
                ->map(fn (DatabaseNotification $n) => $this->present($n)),
        ]);
    }

    public function markRead(Request $request, string $id)
    {
        $request->user()->notifications()->findOrFail($id)->markAsRead();

        return response()->json(['message' => 'ok']);
    }

    public function markAllRead(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['message' => 'ok']);
    }

    public function destroy(Request $request, string $id)
    {
        $request->user()->notifications()->findOrFail($id)->delete();

        return response()->json(['message' => 'ok']);
    }

    private function present(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'data' => $notification->data,
            'read_at' => $notification->read_at,
            'created_at' => $notification->created_at,
            'created_at_ago' => $notification->created_at->diffForHumans(),
        ];
    }
}
