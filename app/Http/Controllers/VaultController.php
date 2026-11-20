<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\User;
use App\Models\Vault;
use App\Services\VaultCrypto;
use App\Services\VaultSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Vault CRUD plus membership/sharing. Every action that touches the DEK requires
 * the vault to be unlocked (the route group carries the vault.unlocked middleware),
 * because resealing the DEK to new members needs the owner's unlocked private key.
 */
class VaultController extends Controller
{
    public function __construct(
        private VaultCrypto $crypto,
        private VaultSession $session,
    ) {}

    public function index(Request $request)
    {
        $vaults = Vault::query()
            ->accessibleBy($request->user())
            ->withCount('items')
            ->with('owner:id,name')
            ->latest()
            ->get()
            ->map(fn (Vault $vault) => $this->presentSummary($vault, $request->user()));

        return Inertia::render('dashboard/vault/index', [
            'vaults' => $vaults,
        ]);
    }

    public function create()
    {
        $this->authorize('create', Vault::class);

        $people = $this->assignableUsers();

        return Inertia::render('dashboard/vault/manage', [
            'assignableUsers' => $people,
            'projectTeams' => $this->projectTeams($people),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Vault::class);

        $validated = $this->validateData($request);
        $user = $request->user();

        $vault = DB::transaction(function () use ($validated, $user) {
            $vault = Vault::query()->create([
                'owner_id' => $user->id,
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
            ]);

            // fresh DEK, sealed to the owner first so they always hold it.
            $dek = $this->crypto->generateDek();
            $vault->members()->attach($user->id, [
                'wrapped_dek' => base64_encode($this->crypto->wrapDekForPublicKey($dek, $user->vault_public_key)),
                'role' => 'owner',
            ]);

            $this->shareWith($vault, $dek, $validated['user_ids'] ?? []);
            sodium_memzero($dek);

            return $vault;
        });

        return redirect()->route('vault.show', $vault)->with('success', 'vault:created');
    }

    public function show(Request $request, Vault $vault)
    {
        $this->authorize('view', $vault);

        $dek = $this->dekFor($vault, $request->user());

        $items = $vault->items()->latest()->get()->map(fn ($item) => [
            'uuid' => $item->uuid,
            'name' => $item->name,
            'content' => $this->crypto->decryptContent($item->encrypted_content, $item->content_nonce, $dek),
            'updated_at' => $item->updated_at,
        ]);

        sodium_memzero($dek);

        return Inertia::render('dashboard/vault/show', [
            'vault' => $this->present($vault, $request->user()),
            'items' => $items,
        ]);
    }

    public function edit(Request $request, Vault $vault)
    {
        $this->authorize('update', $vault);

        $vault->load('members:id,name,avatar');

        $people = $this->assignableUsers();

        return Inertia::render('dashboard/vault/manage', [
            'vault' => $this->present($vault, $request->user()),
            'assignableUsers' => $people,
            'projectTeams' => $this->projectTeams($people),
        ]);
    }

    public function update(Request $request, Vault $vault)
    {
        $this->authorize('update', $vault);

        $validated = $this->validateData($request);

        DB::transaction(function () use ($vault, $validated, $request) {
            $vault->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
            ]);

            $this->syncMembers($vault, $request->user(), $validated['user_ids'] ?? []);
        });

        return redirect()->route('vault.show', $vault)->with('success', 'vault:updated');
    }

    public function destroy(Vault $vault)
    {
        $this->authorize('delete', $vault);

        $vault->delete();

        return redirect()->route('vault.index')->with('success', 'vault:deleted');
    }

    // ------------------------------------------------------------------------------

    // add/remove members to match the given id list, never touching the owner.
    // added members get the DEK resealed to their public key; removed members lose
    // their wrapped copy.
    private function syncMembers(Vault $vault, User $owner, array $userIds): void
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));

        $current = $vault->members()
            ->wherePivot('role', '!=', 'owner')
            ->pluck('users.id')
            ->all();

        $toRemove = array_diff($current, $userIds);
        if ($toRemove) {
            $vault->members()->detach($toRemove);
        }

        $toAdd = array_diff($userIds, $current);
        if ($toAdd) {
            $dek = $this->dekFor($vault, $owner);
            $this->shareWith($vault, $dek, $toAdd);
            sodium_memzero($dek);
        }

        if ($toAdd || $toRemove) {
            $names = fn (array $ids) => User::query()->whereKey($ids)->orderBy('name')->pluck('name')->all();
            AuditLog::record('vault.members_changed', $vault, null, ['added' => $names($toAdd), 'removed' => $names($toRemove)]);
        }
    }

    // seal the DEK to each given user that has vault keys and is not already a member.
    private function shareWith(Vault $vault, string $dek, array $userIds): void
    {
        $users = User::query()
            ->whereIn('id', $userIds)
            ->whereNotNull('vault_public_key')
            ->get();

        foreach ($users as $member) {
            if ($vault->members()->whereKey($member->id)->exists()) {
                continue;
            }

            $vault->members()->attach($member->id, [
                'wrapped_dek' => base64_encode($this->crypto->wrapDekForPublicKey($dek, $member->vault_public_key)),
                'role' => 'member',
            ]);
        }
    }

    // unwrap the vault DEK for a given member using their unlocked private key.
    private function dekFor(Vault $vault, User $user): string
    {
        $wrapped = $vault->wrappedDekFor($user);

        return $this->crypto->unwrapDek($wrapped, $user->vault_public_key, $this->session->privateKey());
    }

    // people the vault can be shared with: everyone the viewer works with on a
    // project (everyone, with admin.users), so a client never gets the full user
    // directory. only people who set up their vault can receive the key; the
    // rest are listed as not ready so the picker can say why.
    private function assignableUsers(): array
    {
        $viewer = request()->user();

        return User::query()
            ->whereNotNull('accepted_at')
            ->whereKeyNot($viewer->id)
            ->when(! $viewer->allows(Permission::AdminUsers), fn ($q) => $q->whereHas('projects', fn ($p) => $p->whereIn('projects.id', $viewer->projects()->pluck('projects.id'))))
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'is_client' => $user->isClient(),
                'ready' => $user->vault_public_key !== null,
            ])
            ->all();
    }

    // one shortcut per project of the viewer: its team members who can receive the
    // key. clients are never part of a team shortcut; they are added by name.
    private function projectTeams(array $people): array
    {
        $pickable = collect($people)->where('ready', true)->where('is_client', false)->pluck('id');

        return request()->user()->projects()
            ->with('users:users.id')
            ->orderBy('name')
            ->get()
            ->map(fn (Project $project) => [
                'uuid' => $project->uuid,
                'name' => $project->name,
                'color' => $project->color,
                'user_ids' => $project->users->pluck('id')->intersect($pickable)->values()->all(),
            ])
            ->filter(fn (array $team) => $team['user_ids'] !== [])
            ->values()
            ->all();
    }

    private function validateData(Request $request): array
    {
        $pickable = collect($this->assignableUsers())->where('ready', true)->pluck('id')->all();

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', Rule::in($pickable)],
        ]);
    }

    private function presentSummary(Vault $vault, User $user): array
    {
        return [
            'uuid' => $vault->uuid,
            'name' => $vault->name,
            'description' => $vault->description,
            'items_count' => $vault->items_count,
            'is_owner' => $vault->isOwner($user),
            'owner' => $vault->owner->name,
            'updated_at' => $vault->updated_at,
        ];
    }

    private function present(Vault $vault, User $user): array
    {
        return [
            'uuid' => $vault->uuid,
            'name' => $vault->name,
            'description' => $vault->description,
            'is_owner' => $vault->isOwner($user),
            'user_ids' => $vault->members
                ->where('pivot.role', '!=', 'owner')
                ->pluck('id')
                ->values(),
            // owner first so they lead the avatar stack in the header.
            'members' => $vault->members
                ->sortByDesc(fn (User $member) => $member->pivot->role === 'owner')
                ->map(fn (User $member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'avatar' => $member->avatar,
                    'role' => $member->pivot->role,
                ])->values(),
        ];
    }
}
