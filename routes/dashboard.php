<?php

use App\Enums\Permission;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CalendarEventController;
use App\Http\Controllers\ClientFormController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentTrashController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\FormTemplateController;
use App\Http\Controllers\GlobalDocumentController;
use App\Http\Controllers\GlobalInvoiceController;
use App\Http\Controllers\GlobalIssueController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\GoalMeasurementController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\LinkedInConnectionController;
use App\Http\Controllers\LinkPreviewController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\MediaUploadController;
use App\Http\Controllers\MetaConnectionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PromptController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SocialPublicationController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TaskColumnController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\TodoController;
use App\Http\Controllers\VaultController;
use App\Http\Controllers\VaultItemController;
use App\Http\Controllers\VaultPasskeyController;
use App\Http\Controllers\VaultRecoveryController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('dashboard')->middleware(['auth', 'verified'])->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('changelog', [DashboardController::class, 'changelog'])->name('changelog');
    Route::get('help', [DashboardController::class, 'help'])->name('help');

    // rich text editor image uploads (any authenticated dashboard user)
    Route::post('media/upload', [MediaUploadController::class, 'store'])->name('media.upload');

    // link unfurl for the editors (youtube embed + opengraph card metadata)
    Route::get('link-preview', [LinkPreviewController::class, 'show'])->name('link-preview');

    // per-user ui preferences (collapsed kanban columns, etc.)
    Route::patch('preferences', [PreferenceController::class, 'update'])->name('preferences.update');

    // profiles: everyone sees the people they work with
    Route::get('people/{user}', [PeopleController::class, 'show'])->name('people.show');

    // global search behind the command palette (documents + prompts the viewer may see)
    Route::get('search', [SearchController::class, 'index'])->name('search.index');

    // notifications (any authenticated user; scoped to own notifications in controller).
    // literal segments declared before {notification} so they don't bind as an id.
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/recent', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

    // per-user sidebar order; declared before projects/{project} so "reorder" is not
    // bound as a project. available to any user who sees the project tree.
    Route::post('projects/reorder', [ProjectController::class, 'reorder'])->name('projects.reorder');

    // per-user archive toggle: hide a project from the sidebar tree for this user only.
    Route::post('projects/{project}/archive', [ProjectController::class, 'archive'])->name('projects.archive');

    // ----------------------------------------------------------------------------------------
    // Administration: one admin.* permission per module (App\Enums\Permission). policies
    // check the same permission again inside each controller. every module lives under
    // /dashboard/admin; the old /dashboard/settings and /dashboard/invoices urls redirect.
    // ----------------------------------------------------------------------------------------

    // administration home: the first module the viewer may open, in the sub-nav order
    Route::get('admin', function (Request $request) {
        $tab = collect([
            'users' => Permission::AdminUsers,
            'roles' => Permission::AdminRoles,
            'projects' => Permission::AdminProjects,
            'timesheets' => Permission::AdminTimesheets,
            'invoices' => Permission::AdminInvoices,
            'tags' => Permission::AdminTags,
            'general' => Permission::AdminSettings,
            'audit' => Permission::AdminAudit,
        ])->search(fn (Permission $permission) => $request->user()->allows($permission));
        abort_if($tab === false, 403);

        return redirect("/dashboard/admin/{$tab}");
    })->name('admin.index');

    Route::redirect('settings', '/dashboard/admin');
    Route::redirect('settings/{tab}', '/dashboard/admin/{tab}')->whereIn('tab', ['general', 'users', 'projects', 'tags']);
    Route::redirect('invoices', '/dashboard/admin/invoices');

    Route::middleware('can:admin.settings')->group(function () {
        Route::get('admin/general', [SettingsController::class, 'index'])->name('admin.settings.index');
        Route::post('admin/general', [SettingsController::class, 'update'])->name('admin.settings.update');
    });

    Route::middleware('can:admin.roles')->group(function () {
        Route::get('admin/roles', [RoleController::class, 'index'])->name('admin.roles.index');
        Route::get('admin/roles/create', [RoleController::class, 'create'])->name('admin.roles.create');
        Route::post('admin/roles', [RoleController::class, 'store'])->name('admin.roles.store');
        Route::get('admin/roles/{role}/edit', [RoleController::class, 'edit'])->name('admin.roles.edit');
        Route::put('admin/roles/{role}', [RoleController::class, 'update'])->name('admin.roles.update');
        Route::delete('admin/roles/{role}', [RoleController::class, 'destroy'])->name('admin.roles.destroy');
    });

    // read-only record of access changes (roles, permissions, shares, members)
    Route::get('admin/audit', [AuditLogController::class, 'index'])->middleware('can:admin.audit')->name('admin.audit.index');

    // everyone's worked hours; rates and costs only with admin.invoices
    Route::get('admin/timesheets', [TimesheetController::class, 'admin'])->middleware('can:admin.timesheets')->name('admin.timesheets.index');

    Route::middleware('can:admin.users')->group(function () {
        // users: the list lives in the administration; create/edit are their own pages
        Route::get('admin/users', [AdminUserController::class, 'index'])->name('admin.users.index');
        Route::get('users/create', [AdminUserController::class, 'create'])->name('admin.users.create');
        Route::post('users', [AdminUserController::class, 'store'])->name('admin.users.store');
        Route::post('users/invitations', [AdminUserController::class, 'invite'])->middleware('throttle:20,1')->name('admin.users.invite');
        Route::post('users/{user}/accept', [AdminUserController::class, 'accept'])->name('admin.users.accept');
        Route::delete('users/{user}/reject', [AdminUserController::class, 'reject'])->name('admin.users.reject');
        Route::get('users/{user}', [AdminUserController::class, 'show'])->name('admin.users.show');
        Route::get('users/{user}/edit', [AdminUserController::class, 'edit'])->name('admin.users.edit');
        Route::post('users/{user}', [AdminUserController::class, 'update'])->name('admin.users.update');
        Route::put('users/{user}/permissions', [AdminUserController::class, 'updatePermissions'])->name('admin.users.permissions');
        Route::post('users/{user}/password-reset', [AdminUserController::class, 'sendPasswordReset'])->name('admin.users.password-reset');
        Route::post('users/{user}/two-factor-reset', [AdminUserController::class, 'resetTwoFactor'])->name('admin.users.two-factor-reset');
        Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');
    });

    Route::middleware('can:admin.tags')->group(function () {
        // tags: the list lives in the administration; create/edit happen in a dialog
        Route::get('admin/tags', [TagController::class, 'index'])->name('admin.tags.index');
        Route::post('tags', [TagController::class, 'store'])->name('admin.tags.store');
        Route::put('tags/{tag}', [TagController::class, 'update'])->name('admin.tags.update');
        Route::delete('tags/{tag}', [TagController::class, 'destroy'])->name('admin.tags.destroy');
    });

    Route::middleware('can:admin.projects')->group(function () {
        // projects (managing needs admin.projects; list/show are scoped per-user below)
        Route::get('admin/projects', [ProjectController::class, 'manage'])->name('admin.projects.index');
        Route::get('projects/create', [ProjectController::class, 'create'])->name('projects.create');
        Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::get('projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
        Route::post('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
        // per-member project permission override (null = role defaults)
        Route::put('projects/{project}/members/{user}/permissions', [ProjectController::class, 'updateMemberPermissions'])->name('projects.members.permissions');
        Route::post('projects/{project}/members', [ProjectController::class, 'addMembers'])->name('projects.members.store');
        Route::delete('projects/{project}/members/{user}', [ProjectController::class, 'removeMember'])->name('projects.members.destroy');
        // board columns; reorder before {column} so it never binds as a column
        Route::post('projects/{project}/columns', [TaskColumnController::class, 'store'])->name('projects.columns.store');
        Route::post('projects/{project}/columns/reorder', [TaskColumnController::class, 'reorder'])->name('projects.columns.reorder');
        Route::put('projects/{project}/columns/{column}', [TaskColumnController::class, 'update'])->name('projects.columns.update');
        Route::delete('projects/{project}/columns/{column}', [TaskColumnController::class, 'destroy'])->name('projects.columns.destroy');
    });

    Route::middleware('can:admin.invoices')->group(function () {
        // global invoicing overview (cross-project, grouped by currency)
        Route::get('admin/invoices', [GlobalInvoiceController::class, 'index'])->name('invoices.index');
        Route::get('admin/invoices/summary', [GlobalInvoiceController::class, 'summary'])->name('invoices.summary');

        // per-project billing; access enforced again in InvoicePolicy
        Route::scopeBindings()->group(function () {
            Route::get('projects/{project}/invoices', [InvoiceController::class, 'index'])->name('projects.invoices.index');
            Route::get('projects/{project}/invoices/summary', [InvoiceController::class, 'summary'])->name('projects.invoices.summary');
            Route::get('projects/{project}/invoices/export', [InvoiceController::class, 'export'])->name('projects.invoices.export');
            Route::get('projects/{project}/invoices/export-preview', [InvoiceController::class, 'exportPreview'])->name('projects.invoices.export-preview');
            Route::post('projects/{project}/invoices', [InvoiceController::class, 'store'])->name('projects.invoices.store');
            Route::put('projects/{project}/invoices/{invoice}', [InvoiceController::class, 'update'])->name('projects.invoices.update');
            Route::delete('projects/{project}/invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('projects.invoices.destroy');
            Route::post('projects/{project}/invoices/{invoice}/payments', [InvoiceController::class, 'storePayment'])->name('projects.invoices.payments.store');
            Route::delete('projects/{project}/invoices/{invoice}/payments/{payment}', [InvoiceController::class, 'destroyPayment'])->name('projects.invoices.payments.destroy');
        });
    });

    // projects: list/show are scoped per-user (admins see all, members/guests assigned)
    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');

    // tasks (project permissions tasks.view / tasks.manage; enforced in TaskController/TaskPolicy)
    Route::scopeBindings()->group(function () {
        Route::get('projects/{project}/tasks', [TaskController::class, 'index'])->name('projects.tasks.index');
        Route::post('projects/{project}/tasks/notify-clients', [TaskController::class, 'notifyClients'])->middleware('throttle:10,1')->name('projects.tasks.clients.notify');
        Route::post('projects/{project}/tasks/reorder', [TaskController::class, 'reorder'])->name('projects.tasks.reorder');
        Route::post('projects/{project}/tasks/bulk-delete', [TaskController::class, 'bulkDestroy'])->name('projects.tasks.bulk-delete');
        Route::post('projects/{project}/tasks/bulk-archive', [TaskController::class, 'bulkArchive'])->name('projects.tasks.bulk-archive');
        Route::post('projects/{project}/tasks', [TaskController::class, 'store'])->name('projects.tasks.store');
        Route::get('projects/{project}/tasks/{task}', [TaskController::class, 'show'])->name('projects.tasks.show');
        Route::get('projects/{project}/tasks/{task}/children', [TaskController::class, 'recurringChildren'])->name('projects.tasks.children');
        Route::put('projects/{project}/tasks/{task}', [TaskController::class, 'update'])->name('projects.tasks.update');
        Route::post('projects/{project}/tasks/{task}/disable-recurrence', [TaskController::class, 'disableRecurrence'])->name('projects.tasks.disable-recurrence');
        Route::delete('projects/{project}/tasks/{task}', [TaskController::class, 'destroy'])->name('projects.tasks.destroy');

        // per-day worked time log for a task
        Route::post('projects/{project}/tasks/{task}/time', [TaskController::class, 'storeTime'])->name('projects.tasks.time.store');
        Route::delete('projects/{project}/tasks/{task}/time/{timeEntry}', [TaskController::class, 'destroyTime'])->name('projects.tasks.time.destroy');
    });

    // measurable project goals (project permissions goals.view / goals.manage).
    Route::scopeBindings()->group(function () {
        Route::get('projects/{project}/goals', [GoalController::class, 'index'])->name('projects.goals.index');
        Route::post('projects/{project}/goals', [GoalController::class, 'store'])->name('projects.goals.store');
        Route::put('projects/{project}/goals/{goal}', [GoalController::class, 'update'])->name('projects.goals.update');
        Route::delete('projects/{project}/goals/{goal}', [GoalController::class, 'destroy'])->name('projects.goals.destroy');
        Route::post('projects/{project}/goals/{goal}/measurements', [GoalMeasurementController::class, 'store'])
            ->name('projects.goals.measurements.store');
    });

    // project marketing: brand profile and the social accounts the project reads
    // (project permissions marketing.view / marketing.manage).
    Route::get('projects/{project}/marketing', [MarketingController::class, 'index'])->name('projects.marketing.index');
    Route::put('projects/{project}/marketing/profile', [MarketingController::class, 'updateProfile'])->name('projects.marketing.profile.update');
    Route::post('projects/{project}/marketing/accounts', [MarketingController::class, 'attachAccount'])->name('projects.marketing.accounts.attach');
    Route::delete('projects/{project}/marketing/accounts/{account}', [MarketingController::class, 'detachAccount'])->name('projects.marketing.accounts.detach');
    Route::get('projects/{project}/marketing/linkedin/connect', [LinkedInConnectionController::class, 'connect'])->name('projects.marketing.linkedin.connect');
    Route::post('projects/{project}/marketing/sync', [MarketingController::class, 'sync'])->name('projects.marketing.sync');

    // social publications: compose, schedule, approve (SocialPublicationController checks
    // marketing.manage / marketing.approve). create before {publication} so it never binds.
    Route::post('projects/{project}/marketing/media', [SocialPublicationController::class, 'upload'])->name('projects.marketing.media.upload');
    Route::post('projects/{project}/marketing/notify-clients', [SocialPublicationController::class, 'notifyClients'])->middleware('throttle:10,1')->name('projects.marketing.clients.notify');
    Route::get('projects/{project}/marketing/publications/create', [SocialPublicationController::class, 'create'])->name('projects.marketing.publications.create');
    Route::post('projects/{project}/marketing/publications', [SocialPublicationController::class, 'store'])->name('projects.marketing.publications.store');
    Route::get('projects/{project}/marketing/publications/{publication}/edit', [SocialPublicationController::class, 'edit'])->name('projects.marketing.publications.edit');
    Route::put('projects/{project}/marketing/publications/{publication}', [SocialPublicationController::class, 'update'])->name('projects.marketing.publications.update');
    Route::delete('projects/{project}/marketing/publications/{publication}', [SocialPublicationController::class, 'destroy'])->name('projects.marketing.publications.destroy');
    Route::post('projects/{project}/marketing/publications/{publication}/approve', [SocialPublicationController::class, 'approve'])->name('projects.marketing.publications.approve');
    Route::post('projects/{project}/marketing/publications/{publication}/reject', [SocialPublicationController::class, 'reject'])->name('projects.marketing.publications.reject');
    Route::post('projects/{project}/marketing/publications/{publication}/retry', [SocialPublicationController::class, 'retry'])->name('projects.marketing.publications.retry');

    // agency-wide meta connection (callback lives in routes/web.php at a fixed path)
    Route::middleware('can:admin.settings')->group(function () {
        Route::get('marketing/meta/connect', [MetaConnectionController::class, 'connect'])->name('marketing.meta.connect');
        Route::delete('marketing/meta/{connection}', [MetaConnectionController::class, 'disconnect'])->name('marketing.meta.disconnect');
    });

    // timesheet: the viewer's own worked hours (feature permission timesheet.view).
    // the per-user detail is shared with the admin view and checks access itself.
    Route::get('timesheet/{user}', [TimesheetController::class, 'show'])->name('timesheet.show');
    Route::middleware('can:timesheet.view')->group(function () {
        Route::get('timesheet', [TimesheetController::class, 'index'])->name('timesheet.index');
        // task-less personal entries; declared before {user} so they don't bind as a user
        Route::post('timesheet/entries', [TimesheetController::class, 'storeEntry'])->name('timesheet.entries.store');
        Route::delete('timesheet/entries/{entry}', [TimesheetController::class, 'destroyEntry'])->name('timesheet.entries.destroy');
    });

    // issues (client-facing tickets; project permissions issues.view / create /
    // triage / internal, enforced in IssueController/IssuePolicy).
    Route::scopeBindings()->group(function () {
        Route::get('projects/{project}/issues', [IssueController::class, 'index'])->name('projects.issues.index');
        Route::post('projects/{project}/issues', [IssueController::class, 'store'])->name('projects.issues.store');
        Route::put('projects/{project}/issues/{issue}', [IssueController::class, 'update'])->name('projects.issues.update');
        Route::delete('projects/{project}/issues/{issue}', [IssueController::class, 'destroy'])->name('projects.issues.destroy');
        // the reporter confirms or rejects a resolution
        Route::post('projects/{project}/issues/{issue}/review', [IssueController::class, 'review'])->name('projects.issues.review');

        // issue comment thread
        Route::post('projects/{project}/issues/{issue}/comments', [IssueController::class, 'storeComment'])->name('projects.issues.comments.store');
        Route::delete('projects/{project}/issues/{issue}/comments/{comment}', [IssueController::class, 'destroyComment'])->name('projects.issues.comments.destroy');
    });

    // cross-project issues overview (scoped per-user; admins see all)
    Route::get('issues', [GlobalIssueController::class, 'index'])->name('issues.index');

    // documents. two kinds share one resource: project documents (created under a
    // project, governed by the per-document role matrix plus per-user overrides) and
    // personal documents (no project, private to the creator + shared users).
    // Listing/creating a project document is project-scoped; every single-document
    // action is top-level and works for both kinds (the project, if any, comes from
    // the document). Access is enforced in DocumentController/DocumentPolicy. Deletes
    // are soft: trash routes are declared before {document} so the literal segments
    // never bind as a model.
    Route::get('projects/{project}/documents', [DocumentController::class, 'index'])->name('projects.documents.index');
    Route::post('projects/{project}/documents', [DocumentController::class, 'store'])->name('projects.documents.store');
    Route::post('projects/{project}/folders', [FolderController::class, 'store'])->name('projects.folders.store');

    // the global browser, personal documents/folders and the trash need the
    // documents.use feature; single-document routes stay policy-only because a
    // project document can be shared with anyone assigned to its project.
    Route::middleware('can:documents.use')->group(function () {
        Route::get('documents', [GlobalDocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentController::class, 'storePersonal'])->name('documents.store');

        Route::get('documents/trash', [DocumentTrashController::class, 'index'])->name('documents.trash');
        Route::delete('documents/trash/empty', [DocumentTrashController::class, 'empty'])->name('documents.trash.empty');

        Route::post('folders', [FolderController::class, 'storePersonal'])->name('folders.store');

        // per-person shares of a personal folder (read / write, reaching everything inside)
        Route::post('folders/{folder}/shares', [FolderController::class, 'storeShare'])->name('folders.shares.store');
        Route::delete('folders/{folder}/shares/{user}', [FolderController::class, 'destroyShare'])->name('folders.shares.destroy');
    });

    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('documents/{document}/edit', [DocumentController::class, 'edit'])->name('documents.edit');
    Route::post('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    Route::post('documents/{document}/restore', [DocumentTrashController::class, 'restore'])->name('documents.restore')->withTrashed();
    Route::delete('documents/{document}/force', [DocumentTrashController::class, 'force'])->name('documents.force')->withTrashed();
    Route::post('documents/{document}/move', [DocumentController::class, 'move'])->name('documents.move');
    Route::post('documents/{document}/rename', [DocumentController::class, 'rename'])->name('documents.rename');
    Route::post('documents/{document}/duplicate', [DocumentController::class, 'duplicate'])->name('documents.duplicate');
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
    Route::post('documents/{document}/public', [DocumentController::class, 'setPublic'])->name('documents.public.set');
    Route::post('documents/{document}/access', [DocumentController::class, 'updateAccess'])->name('documents.access.update');
    Route::post('documents/{document}/invites', [DocumentController::class, 'storeInvite'])->name('documents.invites.store');
    Route::delete('documents/{document}/invites/{user}', [DocumentController::class, 'destroyInvite'])->name('documents.invites.destroy');

    // folders: organizational tree for documents, never a permission boundary.
    // deleting trashes the whole subtree; restore brings it back.
    Route::put('folders/{folder}', [FolderController::class, 'update'])->name('folders.update');
    Route::delete('folders/{folder}', [FolderController::class, 'destroy'])->name('folders.destroy');
    Route::post('folders/{folder}/restore', [DocumentTrashController::class, 'restoreFolder'])->name('folders.restore')->withTrashed();
    Route::delete('folders/{folder}/force', [DocumentTrashController::class, 'forceFolder'])->name('folders.force')->withTrashed();

    // vault: encrypted secret store. passkey/unlock/recovery screens are open to any
    // authenticated user (no unlock required - they establish the unlock). everything
    // that touches secret data sits behind vault.unlocked, which also bounces users
    // with no keys to setup. create is declared before {vault} so it is not bound.
    // inertia.encrypt keeps decrypted secrets and the recovery code out of the plain browser
    // history; lock and logout clear it (Inertia::clearHistory)
    Route::middleware(['can:vault.use', 'inertia.encrypt'])->group(function () {
        Route::get('vault/setup', [VaultPasskeyController::class, 'setup'])->name('vault.setup');
        Route::post('vault/setup', [VaultPasskeyController::class, 'store'])->name('vault.setup.store');
        Route::get('vault/unlock', [VaultPasskeyController::class, 'unlock'])->name('vault.unlock');
        Route::post('vault/unlock', [VaultPasskeyController::class, 'open'])->name('vault.unlock.open');
        Route::post('vault/lock', [VaultPasskeyController::class, 'lock'])->name('vault.lock');
        Route::get('vault/recover', [VaultRecoveryController::class, 'show'])->name('vault.recover');
        Route::post('vault/recover', [VaultRecoveryController::class, 'recover'])->name('vault.recover.store');

        Route::middleware('vault.unlocked')->group(function () {
            Route::get('vault', [VaultController::class, 'index'])->name('vault.index');
            Route::get('vault/create', [VaultController::class, 'create'])->name('vault.create');
            Route::post('vault', [VaultController::class, 'store'])->name('vault.store');
            Route::get('vault/{vault}', [VaultController::class, 'show'])->name('vault.show');
            Route::get('vault/{vault}/edit', [VaultController::class, 'edit'])->name('vault.edit');
            Route::put('vault/{vault}', [VaultController::class, 'update'])->name('vault.update');
            Route::delete('vault/{vault}', [VaultController::class, 'destroy'])->name('vault.destroy');

            Route::post('vault/{vault}/items', [VaultItemController::class, 'store'])->name('vault.items.store');
            Route::put('vault/items/{item}', [VaultItemController::class, 'update'])->name('vault.items.update');
            Route::delete('vault/items/{item}', [VaultItemController::class, 'destroy'])->name('vault.items.destroy');
        });
    });

    // calendar (personal events with recurrence + reminders; ownership enforced in
    // CalendarEventPolicy). events are fetched as JSON per visible date range.
    Route::middleware('can:calendar.use')->group(function () {
        Route::get('calendar', [CalendarController::class, 'index'])->name('calendar.index');
        Route::get('calendar/events', [CalendarEventController::class, 'index'])->name('calendar.events.index');
        Route::post('calendar/events', [CalendarEventController::class, 'store'])->name('calendar.events.store');
        Route::put('calendar/events/{event}', [CalendarEventController::class, 'update'])->name('calendar.events.update');
        Route::delete('calendar/events/{event}', [CalendarEventController::class, 'destroy'])->name('calendar.events.destroy');

        // per-user google calendar binding (callback lives in routes/web.php at a fixed path)
        Route::get('calendar/google/connect', [GoogleCalendarController::class, 'connect'])->name('calendar.google.connect');
        Route::post('calendar/google/sync', [GoogleCalendarController::class, 'syncNow'])->name('calendar.google.sync');
        Route::delete('calendar/google', [GoogleCalendarController::class, 'disconnect'])->name('calendar.google.disconnect');
    });

    // personal todo list (private per user; never shared. TodoPolicy enforces ownership)
    Route::middleware('can:todo.use')->group(function () {
        Route::get('todo', [TodoController::class, 'index'])->name('todo.index');
        Route::post('todo', [TodoController::class, 'store'])->name('todo.store');
        // declared before {todo} so "completed" is not bound as a model
        Route::delete('todo/completed', [TodoController::class, 'destroyCompleted'])->name('todo.completed.destroy');
        Route::put('todo/{todo}', [TodoController::class, 'update'])->name('todo.update');
        Route::delete('todo/{todo}', [TodoController::class, 'destroy'])->name('todo.destroy');
    });

    // forms sent to clients and the templates behind them. templates are declared
    // before {form}. the client's side lives in routes/web.php (f/{token}).
    Route::middleware('can:forms.use')->group(function () {
        Route::get('projects/{project}/forms', [ClientFormController::class, 'projectIndex'])->name('projects.forms.index');
        Route::get('forms', [ClientFormController::class, 'index'])->name('forms.index');
        Route::post('forms', [ClientFormController::class, 'store'])->name('forms.store');
        Route::get('forms/templates/create', [FormTemplateController::class, 'create'])->name('forms.templates.create');
        Route::post('forms/templates', [FormTemplateController::class, 'store'])->name('forms.templates.store');
        Route::get('forms/templates/{template}/edit', [FormTemplateController::class, 'edit'])->name('forms.templates.edit');
        Route::put('forms/templates/{template}', [FormTemplateController::class, 'update'])->name('forms.templates.update');
        Route::post('forms/templates/{template}/duplicate', [FormTemplateController::class, 'duplicate'])->name('forms.templates.duplicate');
        Route::delete('forms/templates/{template}', [FormTemplateController::class, 'destroy'])->name('forms.templates.destroy');
        Route::get('forms/{form}', [ClientFormController::class, 'show'])->name('forms.show');
        Route::put('forms/{form}', [ClientFormController::class, 'update'])->name('forms.update');
        Route::delete('forms/{form}', [ClientFormController::class, 'destroy'])->name('forms.destroy');
        Route::post('forms/{form}/send', [ClientFormController::class, 'send'])->middleware('throttle:10,1')->name('forms.send');
        Route::get('forms/{form}/files/{file}', [ClientFormController::class, 'download'])->name('forms.files.download');
    });

    // prompt templates (personal; markdown body with {{variable}} placeholders filled
    // on the show page). access enforced in PromptController/PromptPolicy. create and
    // edit happen in a dialog on the index page, so there are no dedicated form routes.
    Route::middleware('can:prompts.use')->group(function () {
        Route::get('prompts', [PromptController::class, 'index'])->name('prompts.index');
        Route::post('prompts', [PromptController::class, 'store'])->name('prompts.store');
        Route::get('prompts/{prompt}', [PromptController::class, 'show'])->name('prompts.show');
        Route::put('prompts/{prompt}', [PromptController::class, 'update'])->name('prompts.update');
        Route::delete('prompts/{prompt}', [PromptController::class, 'destroy'])->name('prompts.destroy');
        Route::post('prompts/{prompt}/members', [PromptController::class, 'storeMember'])->name('prompts.members.store');
        Route::delete('prompts/{prompt}/members/{user}', [PromptController::class, 'destroyMember'])->name('prompts.members.destroy');
    });

});
