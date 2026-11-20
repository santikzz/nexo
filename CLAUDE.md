# Nexo

Self-hosted workspace for a team and its clients: projects, tasks, issues, time
tracking, invoices, documents, calendar, prompts and a shared vault. Laravel +
Inertia + React. Build new features by following the patterns already in the repo.

## Stack

| Layer | Tech |
|---|---|
| Backend | Laravel 12, PHP 8.2 |
| Runtime | Laravel Octane |
| Auth | Laravel Sanctum + Socialite (Google) + Spatie Permission |
| Frontend | React 19, TypeScript, Inertia.js, Wayfinder |
| UI | Tailwind CSS v4, shadcn/ui (Radix primitives), lucide-react icons |
| Forms | react-hook-form + zod via `SchemaForm` |
| Data fetching | Tanstack Query |
| Tables | Tanstack Table via `DataTable` |
| i18n | react-i18next (flat `en.json` / `es.json`) |
| Tests | Pest |

## Architecture

Inertia-driven. No separate API layer for the dashboard . controllers return
`Inertia::render(...)` responses and Sanctum handles session auth. A token-based
API (`routes/api.php`) exists for clients that need it.

### Roles and permissions

Roles are permission bundles (`App\Models\Role`, stored on
`roles.feature_permissions` / `roles.project_permissions`). A user can hold
several roles; permissions add up. Built-in roles: `admin` (locked super admin),
`member`, `guest` (a client who reports issues). Access is decided by two
permission layers:

- **Global** (`App\Enums\Permission`, `User::allows()`): feature permissions
  (timesheet, calendar, prompts, todo, vault, documents) and one `admin.*`
  permission per administration module (users, roles, projects, timesheets,
  invoices, tags, settings). Routes use `can:{permission}`; nav items declare
  `permission`.
- **Project** (`App\Enums\ProjectPermission`, `project_user.permissions`
  override, `User::canInProject()` / `Project::allows()`): tasks, goals, issues,
  documents, each split into view/manage-style abilities.

A `null` override means what the roles grant. Never use `hasRole()` or
`isAdmin()` for an access decision: check the permission. A user can only grant
what they hold (`User::canGrant()`). Authorize real actions with **policies**,
not just route middleware.

## The reference resource: Users

`Users` is the worked example of a full dashboard CRUD. Copy its shape when adding
a new resource:

- Controller: `app/Http/Controllers/AdminUserController.php` . `index` (paginated +
  filtered), `create`, `store`, `show`, `edit`, `update`, `destroy`. One private
  `validateData()` shared by store/update; a `present()` helper shapes the payload.
- Policy: `app/Policies/UserPolicy.php` . every action authorized via `$this->authorize(...)`.
- Routes: `routes/dashboard.php` . list the routes explicitly; put `create` before
  `{user}` so it doesn't bind as a model. Routes with file uploads use `POST`.
- Pages: `resources/js/pages/dashboard/admin/users.tsx` (index) and
  `resources/js/pages/dashboard/users/{create,edit,show}.tsx`.
- Tests: `tests/Feature/Dashboard/UserManagementTest.php`.

## Backend conventions

- One class per file. Models in `app/Models/`, policies in `app/Policies/`
  (auto-discovered via naming convention).
- Follow PSR-12 and Laravel naming conventions. Run `./vendor/bin/pint` before done.
- Controllers extend the base `Controller` (which uses `AuthorizesRequests`).
  Authorize every action through a policy.
- Validate in the controller; share one `validateData()` method between store/update.
- Settings: use the `setting('key', 'default')` helper backed by the `settings`
  table for dynamic config.
- Prefer early returns and strong input validation. Guard against bad input.

### Migrations

The app is **already deployed to production**. Never edit an existing migration to
change the schema . it has already run on prod. To change a table, add a **new**
additive migration named `add_*` (e.g. `add_color_to_projects_table`) using
`Schema::table(...)`, with a matching `down()`. Only the original `create_*`
migrations may define a table's initial shape.

### Media / file uploads

Files live on the configurable media disk, set via `MEDIA_PUBLIC_DISK` in `.env`
(`public` / `s3` / `r2`) . switching disks needs no code changes.

- `mediaDisk()` returns the disk name; `mediaUrl($path)` resolves a stored path to
  a URL. DB columns store the **raw relative path**, never a full URL.
- Models with uploads use the `HasMediaAssets` trait (`app/Models/Concerns/`):
  implement `mediaDir()`, then `replaceMedia()` / `deleteMedia()` / `deleteAllMedia()`.
  Delete all media on the model `deleting` event. Expose each media column via a
  `mediaUrl()` accessor. See `User` for the pattern.
- Every image upload goes through `App\Services\ImageOptimizer` (GD): it is shrunk,
  re-encoded to webp (metadata and smuggled bytes dropped) and stored under a random
  `.webp` name. List image columns in the model's `mediaSizes()` (`attribute =>
  [cover|fit, width, height]`) and validate with `...ImageOptimizer::rules()`
  (jpg/png/webp/gif, 5 MB, 6000 px a side). Columns not in `mediaSizes()` (document
  files) are stored as uploaded. Editor images (`media/upload`) are fit into
  2000x2000; a gif stays as uploaded so it keeps playing.
- File fields start with the saved url: submit them through `fileFieldValue()`
  (`schema-form/utils.ts`) so an untouched image is left out instead of re-sent.
- Local `public` disk needs `php artisan storage:link`. Cloud disks need
  `league/flysystem-aws-s3-v3` (already required).

## Frontend conventions

- `t()` is a **global** function . never import or define it. Keys are namespaced
  `t('namespace:key')`, e.g. `t('common:save')`, `t('users:create')`.
- Translations live in `resources/js/locales/en.json` and `es.json` (flat files,
  namespaced by top-level key). Add every new key to **both** files.
- Reuse existing components first: shadcn/ui primitives in `components/ui/`, custom
  building blocks in `components/nebula/`, and admin pieces in `components/admin/`.
  Don't reinvent what's already abstracted.
- Dashboard pages use `AdminLayout` from `components/admin/admin-layout.tsx`. Add
  nav links there.
- Lists use `DataTable` from `components/data-table/data-table.tsx` (server-side
  pagination/sorting/filtering, paired with the `HasTableFilters` trait backend-side).
- Forms use `SchemaForm` from `components/nebula/schema-form/` . define fields as a
  typed config array + a zod schema. Use `toFormData()` for forms with file fields.
  See `components/nebula/schema-form/USUAGE.md`.
- Destructive actions use `ConfirmDeleteDialog` / `ConfirmDeleteSimpleDialog`.
- Break large components into smaller focused ones . no 1000-line files.

## Tests

Always keep tests up to date. When you add or change a controller, model, policy,
or route, add or update the matching test in the same change. Run
`php artisan test` before considering a change done.

- Feature tests in `tests/Feature/` cover the full HTTP flow (route, middleware,
  policy, validation, DB).
- Unit tests in `tests/Unit/` cover pure logic in isolation.
- For every dashboard resource, assert beyond the happy path:
  - **Guest/auth**: unauthenticated requests redirect to login.
  - **Role enforcement**: non-admins get 403; each role only does what it's allowed.
  - **Authorization edge cases**: e.g. an admin cannot delete their own account.
  - **Validation**: required fields, unique constraints, rejected enum values.
  - **Media**: uploads store a file (`Storage::fake(mediaDisk())`) and persist the raw path.

## Docs

Keep `README.md` and this file in sync with the code. Update them when you add or
change a feature, an env variable, the role/permission model, or an architectural
pattern.
