<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A role is a named bundle of permissions. The bundle is stored on the role
 * (feature_permissions / project_permissions); null means the built-in
 * defaults of the role name. The admin role is the locked super admin and
 * always holds everything. Values that are no longer in the catalog drop out.
 *
 * A client role marks its holders as the client: inside a project they only
 * see what the team shares with the client. Client roles never hold admin.*.
 */
class Role extends SpatieRole
{
    public const SUPER = 'admin';

    // built-in roles: their names are referenced by the defaults, so they are
    // never renamed or deleted.
    public const BUILT_IN = ['admin', 'member', 'guest'];

    protected function casts(): array
    {
        return [
            'feature_permissions' => 'array',
            'project_permissions' => 'array',
            'is_client' => 'boolean',
        ];
    }

    public function isSuper(): bool
    {
        return $this->name === self::SUPER;
    }

    public function isBuiltIn(): bool
    {
        return in_array($this->name, self::BUILT_IN, true);
    }

    public function isClient(): bool
    {
        return ! $this->isSuper() && ($this->is_client ?? $this->name === 'guest');
    }

    /** @return list<string> */
    public function featurePermissions(): array
    {
        if ($this->isSuper()) {
            return Permission::values();
        }

        $granted = array_intersect(Permission::values(), $this->feature_permissions ?? Permission::defaultsFor($this->name));

        // a client role can never open the administration or use the api, whatever is stored
        return array_values($this->isClient() ? array_intersect($granted, Permission::clientValues()) : $granted);
    }

    /** @return list<string> */
    public function projectPermissions(): array
    {
        if ($this->isSuper()) {
            return ProjectPermission::values();
        }

        return array_values(array_intersect(ProjectPermission::values(), $this->project_permissions ?? ProjectPermission::defaultsFor($this->name)));
    }
}
