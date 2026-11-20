<?php

namespace App\Http\Middleware;

use App\Support\NavCache;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        if ($user) {
            $userdata = [
                ...$user->toArray(),
                // effective global feature permissions (App\Enums\Permission)
                'permissions' => $user->featurePermissions(),
                'roles' => $user->getRoleNames()->toArray(),
                // a client only sees what the team shares with the client
                'is_client' => $user->isClient(),
            ];
        }

        return [
            ...parent::share($request),
            // 'name' => config('app.name'),
            'auth' => [
                'user' => $userdata ?? null,
            ],

            // sidebar tree + attention counts. closures are only evaluated by Inertia
            // on full page loads (skipped on partial reloads), and the data itself is
            // cached per user in NavCache, so most page navigations run no nav queries.
            'navProjects' => fn () => $user ? NavCache::projects($user) : [],
            'navCounts' => fn () => $user ? NavCache::counts($user) : [],

            // unread notification count for the header bell (live-updated via echo).
            'unreadNotifications' => fn () => $user ? $user->unreadNotifications()->count() : 0,

            // 'sidebarOpen' => !$request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',

            // flash toast messages
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                // 'result' => $request->session()->get('result'),
            ],

        ];
    }
}
