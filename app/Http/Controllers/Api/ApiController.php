<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Base of the REST api (/api/v1). Every action takes plain keys (a project or
 * document uuid, a task or issue ref) and resolves them inside what the token's
 * owner can reach, so the mcp tools run the same actions (App\Mcp\Tools\ApiTool).
 * Actions read the user from $request->user(), never from request(): an mcp
 * tool passes its own request.
 */
abstract class ApiController extends Controller
{
    private const PER_PAGE = 25;

    /** @return array<string, list<string>> */
    protected function pageRules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    // one compact page for rest and mcp, without urls: an mcp client has none
    /**
     * @param  array<string, mixed>  $validated
     * @return array{data: list<array<string, mixed>>, page: int, per_page: int, total: int, has_more: bool}
     */
    protected function paginate(Builder $query, array $validated, Closure $present): array
    {
        $page = $query->paginate($validated['per_page'] ?? self::PER_PAGE, ['*'], 'page', $validated['page'] ?? 1);

        return [
            'data' => $page->getCollection()->map($present)->values()->all(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'has_more' => $page->hasMorePages(),
        ];
    }

    // a uuid column fails with a database error on a malformed value, so check it first
    protected function uuid(string $value): string
    {
        abort_unless(Str::isUuid($value), 404);

        return $value;
    }

    // the app shows refs as "#100123"; accept both forms
    protected function ref(string $value): string
    {
        return ltrim(trim($value), '#');
    }

    /** @return array{id: int, name: string}|null */
    protected function person(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->name] : null;
    }
}
