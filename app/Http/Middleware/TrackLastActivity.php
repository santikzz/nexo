<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackLastActivity
{
    // one write per window, not one per request
    private const WINDOW_MINUTES = 10;

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->last_active_at === null || $user->last_active_at->lt(now()->subMinutes(self::WINDOW_MINUTES))) {
            // activity is not an edit of the account: no updated_at, no model events
            User::withoutTimestamps(fn () => $user->forceFill(['last_active_at' => now()])->saveQuietly());
        }

        return $next($request);
    }
}
