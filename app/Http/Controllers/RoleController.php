<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Roles are named permission bundles (see docs/ACCESS-CONTROL.md). A user holds
 * any number of roles and gets the union. Built-in roles keep their name and
 * their client flag; custom roles are fully editable. Every change re-checks
 * anti-escalation: nobody saves a bundle they do not hold themselves.
 */
class RoleController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()->withCount('users')->orderBy('name')->get();

        return Inertia::render('dashboard/admin/roles/index', [
            'roles' => $roles->map(fn (Role $role) => $this->present($role, $request->user()))->values(),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', Role::class);

        return Inertia::render('dashboard/admin/roles/form', $this->formProps($request->user()));
    }

    public function store(Request $request)
    {
        $this->authorize('create', Role::class);

        $validated = $this->validateData($request);

        $role = Role::create([...$validated, 'guard_name' => 'web']);

        AuditLog::record('role.created', $role, $role->name, ['after' => $this->bundle($role)]);

        return redirect()->route('admin.roles.index')->with('success', 'role.created');
    }

    public function edit(Request $request, Role $role)
    {
        $this->authorize('update', $role);

        return Inertia::render('dashboard/admin/roles/form', [
            ...$this->formProps($request->user()),
            'role' => $this->present($role->loadCount('users'), $request->user()),
        ]);
    }

    public function update(Request $request, Role $role)
    {
        $this->authorize('update', $role);

        $before = $this->bundle($role);
        $role->update($this->validateData($request, $role));
        $this->forgetHolders($role);

        AuditLog::record('role.updated', $role, $role->name, ['before' => $before, 'after' => $this->bundle($role->fresh())]);

        return redirect()->route('admin.roles.index')->with('success', 'role.updated');
    }

    public function destroy(Role $role)
    {
        $this->authorize('delete', $role);

        $this->forgetHolders($role);
        AuditLog::record('role.deleted', $role, $role->name, ['before' => $this->bundle($role), 'holders' => $role->users()->pluck('name')->all()]);
        $role->delete();

        return redirect()->route('admin.roles.index')->with('success', 'role.deleted');
    }

    // ------------------------------------------------------------------------------

    // built-in roles keep their name and client flag (the defaults depend on them).
    // a client role can never hold admin.*, and the bundle must be grantable by
    // the current user.
    private function validateData(Request $request, ?Role $role = null): array
    {
        $builtIn = $role?->isBuiltIn() ?? false;

        $validated = $request->validate([
            'name' => [$builtIn ? 'exclude' : 'required', 'string', 'max:40', 'regex:/^[\pL\pN][\pL\pN \-_.]*$/u', Rule::unique('roles', 'name')->ignore($role?->id)],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_client' => [$builtIn ? 'exclude' : 'boolean'],
            'feature_permissions' => ['present', 'array'],
            'feature_permissions.*' => ['distinct', Rule::in(Permission::values())],
            'project_permissions' => ['present', 'array'],
            'project_permissions.*' => ['distinct', Rule::in(ProjectPermission::values())],
        ]);

        $isClient = $builtIn ? $role->isClient() : (bool) ($validated['is_client'] ?? false);

        if ($isClient && array_diff($validated['feature_permissions'], Permission::clientValues()) !== []) {
            throw ValidationException::withMessages(['feature_permissions' => __('A client role cannot open the administration or use the API.')]);
        }

        abort_unless($request->user()->canGrantBundle($validated['feature_permissions'], $validated['project_permissions']), 403);

        return $validated;
    }

    // what a role grants, for the audit log
    private function bundle(Role $role): array
    {
        return [...$role->featurePermissions(), ...array_map(fn (string $ability) => "project:{$ability}", $role->projectPermissions())];
    }

    // the cached project permission maps (and the sidebar) of everyone holding the role
    private function forgetHolders(Role $role): void
    {
        $role->users()->pluck('users.id')->each(fn (int $id) => Project::forgetAccess($id));
    }

    private function formProps(User $actor): array
    {
        return [
            'catalog' => [
                'features' => Permission::featureValues(),
                'client' => Permission::clientValues(),
                'admin' => array_values(array_diff(Permission::values(), Permission::featureValues())),
                'project' => ProjectPermission::values(),
            ],
            // what the current user may hand out; everything else is shown locked
            'grantable' => [
                'features' => $actor->featurePermissions(),
                'project' => $actor->allows(Permission::AdminProjects) ? ProjectPermission::values() : $actor->roleProjectPermissions(),
            ],
        ];
    }

    private function present(Role $role, User $actor): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'color' => $role->color,
            'is_client' => $role->isClient(),
            'is_super' => $role->isSuper(),
            'is_built_in' => $role->isBuiltIn(),
            'users_count' => $role->users_count ?? 0,
            'feature_permissions' => $role->featurePermissions(),
            'project_permissions' => $role->projectPermissions(),
            'can' => [
                'update' => $actor->can('update', $role),
                'delete' => $actor->can('delete', $role),
            ],
        ];
    }
}
