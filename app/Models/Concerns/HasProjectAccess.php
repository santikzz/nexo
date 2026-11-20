<?php

namespace App\Models\Concerns;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Models\Project;
use App\Models\Role;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The two permission layers for a user. Global permissions (Permission) are the
 * union of the user's roles, with users.permissions replacing the feature part;
 * project abilities (ProjectPermission) come from project_user.permissions or
 * the union of the roles. The super admin role and admin.projects hold every
 * project ability. Policies and controllers only call allows() and
 * canInProject(); nothing else reads role names for access decisions.
 */
trait HasProjectAccess
{
    private const PROJECT_ACCESS_TTL = 60;

    // ------------------------------------------------------------------------------
    // GLOBAL PERMISSIONS
    // ------------------------------------------------------------------------------

    /** @return list<string> */
    public function featurePermissions(): array
    {
        if ($this->isAdmin()) {
            return Permission::values();
        }

        $fromRoles = $this->roles->flatMap(fn (Role $role) => $role->featurePermissions())->all();

        // the override only ever replaces feature permissions; admin.* always comes from roles.
        // a client never gets what a client role cannot hold, through the override either
        $features = array_intersect($this->permissions ?? $fromRoles, $this->isClient() ? Permission::clientValues() : Permission::featureValues());
        $admin = array_diff($fromRoles, Permission::featureValues());

        return array_values(array_intersect(Permission::values(), [...$features, ...$admin]));
    }

    // the feature permissions the user's roles grant, before the per-user override
    /** @return list<string> */
    public function roleFeaturePermissions(): array
    {
        return array_values(array_intersect(Permission::featureValues(), $this->roles->flatMap(fn (Role $role) => $role->featurePermissions())->all()));
    }

    public function allows(Permission $permission): bool
    {
        return in_array($permission->value, $this->featurePermissions(), true);
    }

    // anti-escalation: a user can only hand out permissions they hold themselves
    /** @param list<string> $permissions */
    public function canGrant(array $permissions): bool
    {
        return array_diff($permissions, $this->featurePermissions()) === [];
    }

    // a bundle (a role) can only be handed out by someone who holds all of it,
    // inside projects too: their own role defaults, or everything with admin.projects.
    /**
     * @param  list<string>  $features
     * @param  list<string>  $projectAbilities
     */
    public function canGrantBundle(array $features, array $projectAbilities): bool
    {
        $held = $this->allows(Permission::AdminProjects) ? ProjectPermission::values() : $this->roleProjectPermissions();

        return $this->canGrant($features) && array_diff($projectAbilities, $held) === [];
    }

    public function canGrantRole(Role $role): bool
    {
        return $this->canGrantBundle($role->featurePermissions(), $role->projectPermissions());
    }

    // ------------------------------------------------------------------------------
    // PROJECTS
    // ------------------------------------------------------------------------------

    /**
     * Project id to effective permission list, for every project the user is
     * assigned to. Cached per user; forgotten whenever membership or a
     * permission override changes (Project::syncUsers / setMemberPermissions).
     *
     * @return array<int, list<string>>
     */
    public function projectPermissionMap(): array
    {
        return Cache::remember(self::projectAccessKey($this->id), self::PROJECT_ACCESS_TTL, function () {
            $defaults = $this->roleProjectPermissions();

            return DB::table('project_user')
                ->where('user_id', $this->id)
                ->get(['project_id', 'permissions'])
                ->mapWithKeys(fn (object $row) => [
                    (int) $row->project_id => $row->permissions === null ? $defaults : (json_decode($row->permissions, true) ?: []),
                ])
                ->all();
        });
    }

    // what the user's roles grant inside any project they are assigned to
    /** @return list<string> */
    public function roleProjectPermissions(): array
    {
        $granted = $this->roles->flatMap(fn (Role $role) => $role->projectPermissions())->all();

        return array_values(array_intersect(ProjectPermission::values(), $granted));
    }

    /** @return list<string> */
    public function projectPermissions(Project|int $project): array
    {
        if ($this->allows(Permission::AdminProjects)) {
            return ProjectPermission::values();
        }

        $projectId = $project instanceof Project ? $project->id : $project;

        return $this->projectPermissionMap()[$projectId] ?? [];
    }

    public function canInProject(Project|int $project, ProjectPermission $permission): bool
    {
        return in_array($permission->value, $this->projectPermissions($project), true);
    }

    // ids of the user's projects where they hold the permission. admin.projects
    // gets every project id, so callers can always use whereIn on the result.
    /** @return list<int> */
    public function projectIdsWith(ProjectPermission $permission): array
    {
        if ($this->allows(Permission::AdminProjects)) {
            return Project::query()->pluck('id')->all();
        }

        return array_keys(array_filter(
            $this->projectPermissionMap(),
            fn (array $permissions) => in_array($permission->value, $permissions, true),
        ));
    }

    // the locked super admin role. not a shortcut for access checks: use allows().
    public function isAdmin(): bool
    {
        return $this->hasRole(Role::SUPER);
    }

    // a client only sees what the team shares with the client. any client role
    // makes the user a client, so adding a team role never widens what they see.
    public function isClient(): bool
    {
        return ! $this->isAdmin() && $this->roles->contains(fn (Role $role) => $role->isClient());
    }

    public function roleName(): ?string
    {
        return $this->getRoleNames()->first();
    }

    public static function forgetProjectAccess(int $userId): void
    {
        Cache::forget(self::projectAccessKey($userId));
    }

    private static function projectAccessKey(int $userId): string
    {
        return "project_perms:{$userId}";
    }
}
