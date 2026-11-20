<?php

namespace App\Http\Middleware;

use App\Services\VaultSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// guards vault item routes: if the user has not unlocked their vault (or the
// unlocked window has timed out), bounce them to the unlock screen.
class EnsureVaultUnlocked
{
    public function __construct(private VaultSession $vault) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasVaultKeys()) {
            return redirect()->route('vault.setup');
        }

        if (! $this->vault->isUnlocked()) {
            return redirect()->route('vault.unlock');
        }

        return $next($request);
    }
}
