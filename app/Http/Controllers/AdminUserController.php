<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Traits\HasTableFilters;
use App\Mail\InvitationEmail;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\Prompt;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use App\Models\Vault;
use App\Services\ImageOptimizer;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Reference CRUD controller. Mirror this shape for new dashboard resources:
 * authorize via policy, paginate + filter the index, validate in one place,
 * persist media through the model, return back() with a flash key.
 */
class AdminUserController extends Controller
{
    use HasTableFilters;

    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);

        $query = User::query()->with('roles');

        $query = $this->applySearch($query, $request, ['name', 'email']);
        $query = $this->applyRelationFilter($query, $request, 'role', 'role');
        $query = $this->applySorting($query, $request, ['name', 'email', 'created_at']);

        // pending registrations awaiting approval; shown in a table above the list
        $query->whereNotNull('accepted_at');

        $params = $this->getPaginationParams($request);
        $users = $query->paginate($params['per_page'])
            ->withQueryString()
            ->through(fn (User $user) => $user->makeVisible('last_active_at'));

        $pendingUsers = User::query()
            ->whereNull('accepted_at')
            ->latest()
            ->get()
            ->map(fn (User $user) => $this->present($user));

        return Inertia::render('dashboard/admin/users', [
            'people' => $this->transferTargets(),
            'users' => $users,
            'pendingUsers' => $pendingUsers,
            'filters' => $this->getFilterValues($request, ['search', 'role', 'sort', 'direction', 'per_page']),
            'roles' => $this->roleOptions(),
        ]);
    }

    public function create()
    {
        $this->authorize('create', User::class);

        return Inertia::render('dashboard/users/create', [
            'roles' => $this->roleOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', User::class);

        $validated = $this->validateData($request);

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'price_per_hour' => $validated['price_per_hour'] ?? null,
            'currency' => $validated['currency'] ?? null,
        ]);
        $user->save();
        $user->syncRoles($validated['roles'] ?? []);

        if ($request->hasFile('avatar')) {
            $user->setAvatar($request->file('avatar'));
            $user->save();
        }

        AuditLog::record('user.created', $user, $user->name, ['roles' => $validated['roles'] ?? []]);

        return redirect()->route('admin.users.index')->with('success', 'user.created');
    }

    // a single-use registration link. the account it creates skips the approval
    // and gets the role. the super admin role is never offered through a link.
    public function invite(Request $request)
    {
        $this->authorize('create', User::class);

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in(array_diff($this->assignableRoles(), [Role::SUPER]))],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')],
        ]);

        $role = Role::where('name', $validated['role'])->firstOrFail();
        [$invitation, $token] = UserInvitation::issue($request->user(), $role);
        $url = route('register', ['invite' => $token]);

        if (! empty($validated['email'])) {
            Mail::to($validated['email'])->queue(new InvitationEmail($url, $request->user()->name));
        }

        AuditLog::record('user.invited', $invitation, null, array_filter([
            'roles' => [$role->name],
            'email' => $validated['email'] ?? null,
        ]));

        return response()->json([
            'url' => $url,
            'emailed' => ! empty($validated['email']),
        ]);
    }

    public function show(User $user)
    {
        $this->authorize('view', $user);

        $user->load('roles');

        return Inertia::render('dashboard/users/show', [
            'people' => $this->transferTargets(),
            'user' => $this->present($user),
            'roles' => $this->roleOptions(),
        ]);
    }

    public function edit(User $user)
    {
        $this->authorize('update', $user);

        return Inertia::render('dashboard/users/edit', [
            'user' => $this->present($user),
            'roles' => $this->roleOptions(),
            'permissionCatalog' => $user->isClient() ? Permission::clientValues() : Permission::featureValues(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->authorize('update', $user);

        $validated = $this->validateData($request, $user);

        // nobody changes their own roles: no self-escalation, no locking yourself out
        $current = $user->getRoleNames()->sort()->values()->all();
        $next = collect($validated['roles'] ?? [])->sort()->values()->all();
        abort_if($user->is($request->user()) && $current !== $next, 422, 'You cannot change your own roles.');

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->price_per_hour = $validated['price_per_hour'] ?? null;
        $user->currency = $validated['currency'] ?? null;

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        if ($request->hasFile('avatar')) {
            $user->setAvatar($request->file('avatar'));
        }

        $user->save();
        $user->syncRoles($validated['roles'] ?? []);

        // a role change moves the permission defaults; drop the cached maps now
        Project::forgetAccess($user->id);

        if ($current !== $next) {
            AuditLog::record('user.roles_changed', $user, $user->name, ['before' => $current, 'after' => $next]);
        }

        return redirect()->route('admin.users.index')->with('success', 'user.updated');
    }

    // delete an account. their private content can go to one person instead of
    // becoming unreachable (nobody else can ever open it).
    public function destroy(Request $request, User $user)
    {
        $this->authorize('delete', $user);

        $validated = $request->validate([
            'transfer_to' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNotNull('accepted_at'), Rule::notIn([$user->id])],
        ]);
        $heir = isset($validated['transfer_to']) ? User::find($validated['transfer_to']) : null;

        AuditLog::record('user.deleted', $user, $user->name, $heir ? ['transferred_to' => $heir->name] : []);

        DB::transaction(function () use ($user, $heir) {
            if ($heir) {
                $this->transferPrivateContent($user, $heir);
            }

            $user->delete();
        });

        return back()->with('success', 'user.deleted');
    }

    // override of the global feature permissions. null restores the role defaults.
    // admin.* permissions only ever come from roles, never from an override.
    public function updatePermissions(Request $request, User $user)
    {
        $this->authorize('update', $user);

        abort_if($user->isAdmin(), 422, 'Admins always hold every permission.');
        abort_if($user->is($request->user()), 422, 'You cannot change your own feature access.');

        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in($user->isClient() ? Permission::clientValues() : Permission::featureValues())],
        ]);

        // null restores what the roles grant, so the actor must hold all of that too
        $permissions = $validated['permissions'] ?? null;
        abort_unless($request->user()->canGrant($permissions ?? $user->roleFeaturePermissions()), 403);

        $before = $user->permissions;
        $user->update(['permissions' => $permissions === null ? null : array_values($permissions)]);

        AuditLog::record('user.permissions_changed', $user, $user->name, ['before' => $before, 'after' => $user->permissions]);

        return back()->with('success', 'user.permissions_updated');
    }

    // approve a pending registration so the user can sign in
    public function accept(User $user)
    {
        $this->authorize('approve', $user);

        $user->update(['accepted_at' => now()]);

        AuditLog::record('user.approved', $user, $user->name);

        return back()->with('success', 'user.accepted');
    }

    // reject a pending registration by deleting the account
    public function reject(User $user)
    {
        $this->authorize('approve', $user);

        AuditLog::record('user.rejected', $user, $user->name);
        $user->delete();

        return back()->with('success', 'user.rejected');
    }

    // email the user a link to choose a new password. the admin never sees the link.
    public function sendPasswordReset(User $user)
    {
        $this->authorize('update', $user);

        if (! is_null($user->provider)) {
            return back()->with('error', 'user.password_reset_google');
        }

        if (Password::sendResetLink(['email' => $user->email]) === Password::RESET_THROTTLED) {
            return back()->with('error', 'user.password_reset_throttled');
        }

        AuditLog::record('user.password_reset_sent', $user, $user->name);

        return back()->with('success', 'user.password_reset_sent');
    }

    // every second factor and the recovery codes go, so a locked-out person can
    // sign in with the password alone and set a method up again
    public function resetTwoFactor(User $user, TwoFactor $twoFactor)
    {
        $this->authorize('resetTwoFactor', $user);

        if (! $user->hasTwoFactor()) {
            return back();
        }

        $twoFactor->reset($user);
        AuditLog::record('user.two_factor_reset', $user, $user->name);

        return back()->with('success', 'user.two_factor_reset');
    }

    // ------------------------------------------------------------------------------

    // personal documents and folders and prompts change owner; a vault only moves to
    // the heir when they already hold its key (a member), otherwise it is deleted
    // with its owner. query updates fire no events, so the folder access memo and
    // the search index are refreshed by hand.
    private function transferPrivateContent(User $from, User $to): void
    {
        Document::withTrashed()->whereNull('project_id')->where('created_by', $from->id)->update(['created_by' => $to->id]);
        Folder::withTrashed()->whereNull('project_id')->where('created_by', $from->id)->update(['created_by' => $to->id]);
        Prompt::query()->where('user_id', $from->id)->update(['user_id' => $to->id]);

        Vault::query()
            ->where('owner_id', $from->id)
            ->whereHas('members', fn ($query) => $query->whereKey($to->id))
            ->get()
            ->each(function (Vault $vault) use ($to) {
                $vault->update(['owner_id' => $to->id]);
                $vault->members()->updateExistingPivot($to->id, ['role' => 'owner']);
            });

        Folder::$accessVersion++;
        Document::query()->whereNull('project_id')->where('created_by', $to->id)->searchable();
        Prompt::query()->where('user_id', $to->id)->searchable();
    }

    // password is required on create, optional on update. email is unique except
    // for the user being edited. avatar is an optional image handled via the model.
    private function validateData(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
            // zero roles is allowed: the account then opens nothing (deny by default)
            'roles' => ['present', 'nullable', 'array'],
            'roles.*' => ['distinct', Rule::in($this->assignableRoles())],
            'avatar' => ['nullable', ...ImageOptimizer::rules()],
            'price_per_hour' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);
    }

    // accepted accounts that can receive a deleted user's private content
    private function transferTargets(): array
    {
        return User::query()->whereNotNull('accepted_at')->orderBy('name')->get(['id', 'name'])->toArray();
    }

    // roles the current user may hand out: only bundles they fully hold themselves
    /** @return list<string> */
    private function assignableRoles(): array
    {
        $actor = request()->user();

        return Role::orderBy('name')
            ->get()
            ->filter(fn (Role $role) => $actor->canGrantRole($role))
            ->pluck('name')
            ->values()
            ->all();
    }

    // every role with what the pickers and badges need; assignable marks the ones
    // the current user may hand out, the rest render locked.
    private function roleOptions(): array
    {
        $assignable = $this->assignableRoles();

        return Role::orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'name' => $role->name,
                'color' => $role->color,
                'is_client' => $role->isClient(),
                'assignable' => in_array($role->name, $assignable, true),
            ])
            ->all();
    }

    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'uuid' => $user->uuid,
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $user->avatar,
            'price_per_hour' => $user->price_per_hour !== null ? (float) $user->price_per_hour : null,
            'currency' => $user->currency,
            'roles' => $user->getRoleNames()->values(),
            'custom_permissions' => $user->permissions,
            'permissions' => $user->featurePermissions(),
            // what the roles grant for features, the base the override replaces
            'role_permissions' => $user->roleFeaturePermissions(),
            'email_verified_at' => $user->email_verified_at,
            'last_active_at' => $user->last_active_at,
            'two_factor_enabled' => $user->hasTwoFactor(),
            'created_at' => $user->created_at,
        ];
    }
}
