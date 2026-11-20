<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gate of the REST api and the mcp server, after auth:sanctum. Only a
 * personal access token passes: sanctum also accepts the web session, and
 * tokenCan() is always true for a session, so a browser cookie must never
 * reach these routes. The owner must still be allowed to use the api, so a
 * token stops working when its owner loses api.use or becomes a client.
 */
class EnsureApiAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     * @param  string  $surface  rest checks the write ability by http method; on mcp every call
     *                           is a POST, so each write tool checks it instead
     */
    public function handle(Request $request, Closure $next, string $surface = 'rest'): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->currentAccessToken() instanceof PersonalAccessToken, 401, 'A personal access token is required.');
        abort_unless($user->canUseApi(), 403, 'This account cannot use the API.');

        if ($surface === 'rest' && ! $request->isMethodSafe() && $user->tokenCant('write')) {
            abort(403, 'This token is read-only. Create a token with write access to make changes.');
        }

        return $next($request);
    }
}
