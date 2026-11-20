<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Http\Traits\HasTableFilters;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\TaskColumn;
use App\Models\User;
use App\Services\ImageOptimizer;
use App\Support\NavCache;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Projects CRUD. The index/show are visible to every authenticated user but
 * scoped to the projects they can access (admins see all); create/edit/delete
 * are admin-only, enforced through ProjectPolicy.
 */
class ProjectController extends Controller
{
    use HasTableFilters;

    public function index(Request $request)
    {
        $this->authorize('viewAny', Project::class);

        $query = Project::query()
            ->accessibleBy($request->user())
            ->withCount('users');

        $query = $this->applySearch($query, $request, ['name', 'description']);
        $query = $this->applyStatusFilter($query, $request);
        $query = $this->applySorting($query, $request, ['name', 'status', 'created_at']);

        $params = $this->getPaginationParams($request);
        $projects = $query->paginate($params['per_page'])->withQueryString();

        return Inertia::render('dashboard/projects/index', [
            'projects' => $projects,
            'filters' => $this->getFilterValues($request, ['search', 'status', 'sort', 'direction', 'per_page']),
            'statuses' => ProjectStatus::values(),
            'canManage' => $request->user()->allows(Permission::AdminProjects),
        ]);
    }

    // admin-only management list rendered inside the settings tabbed area.
    // route is guarded by can:admin.projects; lists every project regardless of access.
    public function manage(Request $request)
    {
        $this->authorize('create', Project::class);

        $query = Project::query()->withCount('users');

        $query = $this->applySearch($query, $request, ['name', 'description']);
        $query = $this->applyStatusFilter($query, $request);
        $query = $this->applySorting($query, $request, ['name', 'status', 'created_at']);

        $params = $this->getPaginationParams($request);
        $projects = $query->paginate($params['per_page'])->withQueryString();

        return Inertia::render('dashboard/admin/projects', [
            'projects' => $projects,
            'filters' => $this->getFilterValues($request, ['search', 'status', 'sort', 'direction', 'per_page']),
            'statuses' => ProjectStatus::values(),
        ]);
    }

    public function create()
    {
        $this->authorize('create', Project::class);

        return Inertia::render('dashboard/projects/manage', [
            'statuses' => ProjectStatus::values(),
            'assignableUsers' => $this->assignableUsers(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Project::class);

        $validated = $this->validateData($request);

        $project = Project::query()->create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'],
            'color' => $validated['color'],
            'currency' => $validated['currency'],
        ]);

        if ($request->hasFile('logo')) {
            $project->setLogo($request->file('logo'));
            $project->save();
        }

        $project->syncUsers($validated['user_ids'] ?? []);

        return redirect()->route('projects.index')->with('success', 'project.created');
    }

    public function show(Project $project)
    {
        $this->authorize('view', $project);

        $project->load('users.roles');
        $canManage = request()->user()->allows(Permission::AdminProjects);

        return Inertia::render('dashboard/projects/show', [
            'project' => [
                'uuid' => $project->uuid,
                'name' => $project->name,
                'description' => $project->description,
                'status' => $project->status->value,
                'color' => $project->color,
                'currency' => $project->currency,
                'logo' => $project->logo_path,
                'created_at' => $project->created_at,
                'members' => $project->users
                    ->sortBy(fn (User $user) => [$user->isClient(), $user->name])
                    ->values()
                    ->map(fn (User $user) => $this->presentMember($user, $canManage)),
            ],
            'canManage' => $canManage,
            // the member picker and the permission editor, only for the people who manage members
            ...($canManage ? [
                'assignableUsers' => $this->assignableUsers(),
                'permissionCatalog' => ProjectPermission::values(),
            ] : []),
        ]);
    }

    public function edit(Project $project)
    {
        $this->authorize('update', $project);

        $project->load('users.roles');

        return Inertia::render('dashboard/projects/manage', [
            'project' => $this->present($project),
            'statuses' => ProjectStatus::values(),
            'assignableUsers' => $this->assignableUsers(),
            'permissionCatalog' => ProjectPermission::values(),
            'columns' => $project->taskColumns()->withCount('tasks')->get()
                ->map(fn (TaskColumn $column) => [...$column->present(), 'tasks_count' => $column->tasks_count]),
            'taskStatuses' => TaskStatus::values(),
        ]);
    }

    public function update(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $this->validateData($request, $project);

        $project->fill([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'],
            'color' => $validated['color'],
            'currency' => $validated['currency'],
        ]);

        // a file replaces the logo; the key sent empty removes it
        if ($request->hasFile('logo')) {
            $project->setLogo($request->file('logo'));
        } elseif ($request->exists('logo') && $request->input('logo') === null) {
            $project->deleteLogo();
        }

        $project->save();

        // the edit page manages members in its own panel and leaves user_ids out
        if ($request->has('user_ids')) {
            $project->syncUsers($validated['user_ids'] ?? []);
        }

        // name, color and logo show in every member's sidebar and project bar
        foreach ($project->users()->pluck('users.id') as $userId) {
            NavCache::forget($userId);
        }

        return back()->with('success', 'project.updated');
    }

    public function destroy(Project $project)
    {
        $this->authorize('delete', $project);

        $project->delete();

        // never back(): the page that asked may be the deleted project's own
        return redirect()->route('admin.projects.index')->with('success', 'project.deleted');
    }

    public function addMembers(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', Rule::in(array_column($this->assignableUsers(), 'id'))],
        ]);

        $project->syncUsers([...$project->users()->pluck('users.id')->all(), ...$validated['user_ids']]);

        return back()->with('success', 'project.members_added');
    }

    // admin.projects holders stay: they reach every project anyway
    public function removeMember(Project $project, User $user)
    {
        $this->authorize('update', $project);

        abort_unless($project->users()->whereKey($user->id)->exists(), 404);
        abort_if($user->allows(Permission::AdminProjects), 422, 'Admins always belong to every project.');

        $project->syncUsers($project->users()->whereKeyNot($user->id)->pluck('users.id')->all());

        return back()->with('success', 'project.member_removed');
    }

    // per-member override of the project permissions. null restores the defaults
    // of the member's roles. admin.projects is never overridden: it holds everything.
    public function updateMemberPermissions(Request $request, Project $project, User $user)
    {
        $this->authorize('update', $project);

        abort_unless($project->users()->whereKey($user->id)->exists(), 404);
        abort_if($user->allows(Permission::AdminProjects), 422, 'Admins always hold every permission.');

        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(ProjectPermission::values())],
        ]);

        $before = $project->users()->whereKey($user->id)->first()?->pivot->permissions;
        $project->setMemberPermissions($user, $validated['permissions'] ?? null);

        AuditLog::record('project.member_permissions_changed', $project, $project->name, [
            'user' => $user->name,
            'before' => $before ? json_decode($before, true) : null,
            'after' => $validated['permissions'] ?? null,
        ]);

        return back()->with('success', 'project.permissions_updated');
    }

    // persist the sidebar order for the current user only (per-user pivot position).
    // silently ignores uuids the user cannot access or is not attached to.
    public function reorder(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'project_uuids' => ['required', 'array'],
            'project_uuids.*' => ['string'],
        ]);

        $ids = Project::query()
            ->accessibleBy($user)
            ->whereIn('uuid', $validated['project_uuids'])
            ->pluck('id', 'uuid');

        foreach ($validated['project_uuids'] as $position => $uuid) {
            if (isset($ids[$uuid])) {
                $user->projects()->updateExistingPivot($ids[$uuid], ['position' => $position]);
            }
        }

        NavCache::forget($user->id);

        return back();
    }

    // toggle the archived flag for the current user only (per-user pivot).
    // creates the pivot row if missing so admins can archive any accessible project.
    public function archive(Request $request, Project $project)
    {
        $user = $request->user();

        if (! Project::query()->accessibleBy($user)->whereKey($project->id)->exists()) {
            abort(403);
        }

        $validated = $request->validate([
            'archived' => ['required', 'boolean'],
        ]);

        $user->projects()->syncWithoutDetaching([
            $project->id => ['archived' => $validated['archived']],
        ]);

        NavCache::forget($user->id);

        return back();
    }

    // ------------------------------------------------------------------------------

    private function validateData(Request $request, ?Project $project = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('projects')->ignore($project?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(ProjectStatus::values())],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'currency' => ['required', 'string', 'size:3'],
            // no svg: gd cannot rasterize it, and a stored svg can carry a script
            'logo' => ['nullable', ...ImageOptimizer::rules()],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);
    }

    // members and guests are the only roles assignable to a project; admins
    // already have access to everything so they are never listed here.
    private function assignableUsers(): array
    {
        return User::role(['member', 'guest'])
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->roles->first()?->name,
            ])
            ->all();
    }

    private function present(Project $project): array
    {
        return [
            'id' => $project->id,
            'uuid' => $project->uuid,
            'name' => $project->name,
            'description' => $project->description,
            'status' => $project->status->value,
            'color' => $project->color,
            'currency' => $project->currency,
            'logo' => $project->logo_path,
            'user_ids' => $project->users->pluck('id'),
            'users' => $project->users->map(fn (User $user) => $this->presentMember($user, true)),
            'created_at' => $project->created_at,
        ];
    }

    // a project member. the id and the access fields go only to the people who manage members
    private function presentMember(User $user, bool $withAccess): array
    {
        $member = [
            'uuid' => $user->uuid,
            'name' => $user->name,
            'avatar' => $user->avatar,
            'title' => $user->title,
            'is_client' => $user->isClient(),
            // an invite not accepted yet has no profile to open
            'has_profile' => $user->isAccepted(),
            'roles' => $user->roles->map(fn ($role) => ['name' => $role->name, 'color' => $role->color])->values(),
        ];

        if (! $withAccess) {
            return $member;
        }

        $locked = $user->allows(Permission::AdminProjects);
        $custom = $user->pivot->permissions ? json_decode($user->pivot->permissions, true) : null;

        return [
            ...$member,
            'id' => $user->id,
            'locked' => $locked,
            // what the roles grant, the stored override (null = role defaults) and the effective set
            'role_permissions' => $user->roleProjectPermissions(),
            'custom_permissions' => $custom,
            'permissions' => $locked ? ProjectPermission::values() : ($custom ?? $user->roleProjectPermissions()),
        ];
    }
}
