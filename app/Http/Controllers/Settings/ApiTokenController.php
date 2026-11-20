<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The viewer's own personal access tokens, for the REST api and the mcp server.
 * A token acts as its owner, limited to reading unless it was made with write
 * access. Only the sha256 of a token is stored; the plain token is shown once.
 */
class ApiTokenController extends Controller
{
    // days until a token expires; never is allowed, the page warns about it
    public const LIFETIMES = ['7', '30', '90', '365', 'never'];

    public function index(Request $request): Response
    {
        $this->authorize('api.use');

        return Inertia::render('settings/api-tokens', [
            'tokens' => $request->user()->tokens()->latest()->get()->map(fn (PersonalAccessToken $token) => $this->present($token)),
            'lifetimes' => self::LIFETIMES,
            // flashed once by store(), never stored anywhere readable
            'newToken' => $request->session()->get('api_token'),
            'urls' => [
                'mcp' => url('/mcp'),
                'api' => url('/api/v1'),
                'docs' => url('/docs/api'),
                'skill' => route('api-tokens.skill'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('api.use');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'write' => ['boolean'],
            'expires_in' => ['required', Rule::in(self::LIFETIMES)],
        ]);

        $write = (bool) ($validated['write'] ?? false);
        $expiresAt = $validated['expires_in'] === 'never' ? null : now()->addDays((int) $validated['expires_in']);
        $token = $request->user()->createToken($validated['name'], $write ? ['read', 'write'] : ['read'], $expiresAt);

        AuditLog::record('api_token.created', $request->user(), $validated['name'], [
            'write' => $write,
            'expires_on' => $expiresAt?->toDateString() ?? 'never',
        ]);

        // sanctum returns "{id}|{token}"; the token alone finds its row by hash and
        // starts with the prefix, so a leaked one is easy to spot
        return back()->with('api_token', [
            'id' => $token->accessToken->id,
            'token' => explode('|', $token->plainTextToken, 2)[1],
        ]);
    }

    // no api.use check: a person can always revoke their own tokens
    public function destroy(Request $request, int $token): RedirectResponse
    {
        $accessToken = $request->user()->tokens()->findOrFail($token);
        $accessToken->delete();

        AuditLog::record('api_token.revoked', $request->user(), $accessToken->name);

        return back()->with('success', 'api_token.revoked');
    }

    // the agent skill (agentskills.io format) with this server's urls, to drop
    // into ~/.claude/skills/nexo/, ~/.agents/skills/nexo/ or ~/.hermes/skills/nexo/
    public function skill(): SymfonyResponse
    {
        $this->authorize('api.use');

        return response(view('api.skill', ['mcpUrl' => url('/mcp'), 'apiUrl' => url('/api/v1')])->render(), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="SKILL.md"',
        ]);
    }

    private function present(PersonalAccessToken $token): array
    {
        return [
            'id' => $token->id,
            'name' => $token->name,
            'write' => $token->can('write'),
            'last_used_at' => $token->last_used_at,
            'expires_at' => $token->expires_at,
            'created_at' => $token->created_at,
        ];
    }
}
