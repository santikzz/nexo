<?php

namespace App\Http\Controllers;

use App\Enums\DocumentPermission;
use App\Http\Traits\HasTableFilters;
use App\Models\AuditLog;
use App\Models\Prompt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Personal prompt templates. A prompt stores markdown with {{variable}} placeholders;
 * the show page is a playground that fills those variables (with text or a live
 * reference to another prompt) and previews the result. Access via PromptPolicy.
 */
class PromptController extends Controller
{
    use HasTableFilters;

    public function index(Request $request)
    {
        $this->authorize('viewAny', Prompt::class);

        $query = Prompt::query()->with('members')->accessibleBy($request->user());

        $query = $this->applySearch($query, $request, ['title']);
        $query = $this->applySorting($query, $request, ['title', 'created_at', 'updated_at']);

        $params = $this->getPaginationParams($request);
        $user = $request->user();
        $prompts = $query->paginate($params['per_page'])->withQueryString()
            ->through(fn (Prompt $prompt) => $this->present($prompt, withContent: true, viewer: $user));

        return Inertia::render('dashboard/prompts/index', [
            'prompts' => $prompts,
            'filters' => $this->getFilterValues($request, ['search', 'sort', 'direction', 'per_page']),
            'tagSuggestions' => $this->tagSuggestions($request),
            'invitableUsers' => $this->invitableUsers($request->user()),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Prompt::class);

        $validated = $this->validateData($request);

        Prompt::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'content' => $validated['content'],
            'tags' => $validated['tags'] ?? [],
            'is_context' => $validated['is_context'] ?? false,
        ]);

        return back()->with('success', 'prompt.created');
    }

    public function show(Request $request, Prompt $prompt)
    {
        $this->authorize('view', $prompt);

        $prompt->load('members');

        // context prompts the user may reference inside this one (for live injection).
        $injectablePrompts = Prompt::query()
            ->accessibleBy($request->user())
            ->where('is_context', true)
            ->whereKeyNot($prompt->id)
            ->orderBy('title')
            ->get(['uuid', 'title', 'content'])
            ->map(fn (Prompt $other) => [
                'uuid' => $other->uuid,
                'title' => $other->title,
                'content' => $other->content,
            ]);

        return Inertia::render('dashboard/prompts/show', [
            'prompt' => $this->present($prompt, withContent: true, viewer: $request->user()),
            'injectablePrompts' => $injectablePrompts,
        ]);
    }

    public function update(Request $request, Prompt $prompt)
    {
        $this->authorize('update', $prompt);

        $validated = $this->validateData($request);

        $prompt->title = $validated['title'];
        $prompt->description = $validated['description'] ?? null;
        $prompt->content = $validated['content'];
        $prompt->tags = $validated['tags'] ?? [];
        $prompt->is_context = $validated['is_context'] ?? false;
        $prompt->save();

        return back()->with('success', 'prompt.updated');
    }

    public function destroy(Prompt $prompt)
    {
        $this->authorize('delete', $prompt);

        $prompt->delete();

        return redirect()->route('prompts.index')->with('success', 'prompt.deleted');
    }

    // share with one person (read = use it, write = edit it too), or change their level
    public function storeMember(Request $request, Prompt $prompt)
    {
        $this->authorize('share', $prompt);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::in($request->user()->visiblePeople()->pluck('id'))],
            'permission' => ['sometimes', Rule::in([DocumentPermission::Read->value, DocumentPermission::Write->value])],
        ]);

        if ((int) $validated['user_id'] === $prompt->user_id) {
            return back()->withErrors(['user_id' => 'User is already the owner.']);
        }

        $permission = $validated['permission'] ?? DocumentPermission::Read->value;
        $prompt->members()->syncWithoutDetaching([$validated['user_id'] => ['permission' => $permission]]);
        $prompt->searchable();

        AuditLog::record('prompt.shared', $prompt, null, ['user' => User::find($validated['user_id'])?->name, 'permission' => $permission]);

        return back()->with('success', 'prompt.member_added');
    }

    public function destroyMember(Prompt $prompt, string $user)
    {
        $this->authorize('share', $prompt);

        $prompt->members()->detach($user);
        $prompt->searchable();

        AuditLog::record('prompt.unshared', $prompt, null, ['user' => User::find($user)?->name]);

        return back()->with('success', 'prompt.member_removed');
    }

    // ------------------------------------------------------------------------------

    private function validateData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'content' => ['required', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            'is_context' => ['nullable', 'boolean'],
        ]);
    }

    // distinct tags across the user's accessible prompts, for autocomplete.
    private function tagSuggestions(Request $request): array
    {
        return Prompt::query()
            ->accessibleBy($request->user())
            ->pluck('tags')
            ->flatten()
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    private function present(Prompt $prompt, bool $withContent = false, ?User $viewer = null): array
    {
        return [
            'id' => $prompt->id,
            'uuid' => $prompt->uuid,
            'title' => $prompt->title,
            'description' => $prompt->description,
            'tags' => $prompt->tags ?? [],
            'is_context' => $prompt->is_context,
            'content' => $withContent ? $prompt->content : null,
            'members' => $prompt->members->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'avatar' => $u->avatar ? mediaUrl($u->avatar) : null,
                'permission' => $u->pivot->permission,
            ])->all(),
            'is_shared_with_me' => $viewer !== null && $prompt->user_id !== $viewer->id,
            'can' => [
                'update' => $viewer?->can('update', $prompt) ?? false,
                'delete' => $viewer?->can('delete', $prompt) ?? false,
                'share' => $viewer?->can('share', $prompt) ?? false,
            ],
            'updated_at' => $prompt->updated_at,
            'created_at' => $prompt->created_at,
        ];
    }

    // the people the requester can find (never the whole directory for a client);
    // the combobox filters out already-added members.
    private function invitableUsers(User $user): array
    {
        return $user->visiblePeople()
            ->reject(fn (User $u) => $u->id === $user->id)
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'is_client' => $u->isClient(),
            ])
            ->values()
            ->all();
    }
}
