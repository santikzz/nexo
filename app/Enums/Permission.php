<?php

namespace App\Enums;

/**
 * Global permissions. Feature permissions open an area of the app; admin
 * permissions (admin.*) open one module of the administration. A user's
 * effective set is the union of their roles (see App\Models\Role) plus the
 * feature override stored on users.permissions. The admin role always holds
 * every permission. Code checks these through User::allows().
 */
enum Permission: string
{
    case TimesheetView = 'timesheet.view';
    case CalendarUse = 'calendar.use';
    case PromptsUse = 'prompts.use';
    case TodoUse = 'todo.use';
    case VaultUse = 'vault.use';
    case DocumentsUse = 'documents.use';
    case FormsUse = 'forms.use';
    case ApiUse = 'api.use';

    case AdminUsers = 'admin.users';
    case AdminRoles = 'admin.roles';
    case AdminProjects = 'admin.projects';
    case AdminTimesheets = 'admin.timesheets';
    case AdminInvoices = 'admin.invoices';
    case AdminTags = 'admin.tags';
    case AdminSettings = 'admin.settings';
    case AdminAudit = 'admin.audit';

    public function isAdmin(): bool
    {
        return str_starts_with($this->value, 'admin.');
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return list<string> */
    public static function featureValues(): array
    {
        return array_values(array_map(
            fn (self $permission) => $permission->value,
            array_filter(self::cases(), fn (self $permission) => ! $permission->isAdmin()),
        ));
    }

    // what a client may hold: no administration, no forms (they hold what other
    // clients answered), and no api tokens, so an agent never acts with a client's access
    /** @return list<string> */
    public static function clientValues(): array
    {
        return array_values(array_diff(self::featureValues(), [self::FormsUse->value, self::ApiUse->value]));
    }

    // built-in bundle of a role whose roles.feature_permissions is null
    /** @return list<string> */
    public static function defaultsFor(?string $role): array
    {
        return match ($role) {
            'admin' => self::values(),
            'member' => self::featureValues(),
            'guest' => [self::VaultUse->value, self::DocumentsUse->value],
            default => [],
        };
    }
}
