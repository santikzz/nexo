<?php

namespace App\Http\Controllers;

use App\Enums\DocumentPermission;
use App\Enums\DocumentType;
use App\Http\Traits\BrowsesDocuments;
use App\Http\Traits\HasTableFilters;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\User;
use App\Support\DocumentPresenter;
use App\Support\DocumentTreePresenter;
use App\Support\FolderPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Documents come in two kinds sharing one table: "project" documents created under
 * a project (governed by the per-document role matrix plus per-user overrides) and
 * "personal" documents with no project (private to the creator + shared users).
 * Listing and creating a project document is project-scoped; every single-document
 * action is top-level and works for either kind. Access goes through DocumentPolicy
 * and Document::accessFor. Deletes are soft: documents sit in the trash for 7 days
 * (DocumentTrashController) before the scheduled purge removes them for good.
 */
class DocumentController extends Controller
{
    use BrowsesDocuments;
    use HasTableFilters;

    public function index(Request $request, Project $project)
    {
        $this->authorize('viewAny', [Document::class, $project]);

        $user = $request->user();

        $folders = Folder::query()
            ->where('project_id', $project->id)
            ->accessibleBy($user)
            ->with(['parent:id,uuid', 'project:id,uuid,name,color', 'creator'])
            ->withCount([
                'children' => fn (Builder $q) => $q->accessibleBy($user),
                'documents' => fn (Builder $q) => $q->accessibleBy($user),
            ])
            ->orderBy('name')
            ->get();

        [$currentFolder, $breadcrumb, $childFolders] = $this->folderContext($request, $user, $folders);

        $searching = $request->filled('search');

        $documents = $this->browseDocuments($request, $user, $project->id, function (Builder $query) use ($currentFolder) {
            $currentFolder
                ? $query->where('folder_id', $currentFolder->id)
                : $query->whereNull('folder_id');
        });

        return Inertia::render('dashboard/projects/documents/index', [
            'project' => ['uuid' => $project->uuid, 'name' => $project->name],
            'documents' => $documents,
            'folders' => $searching ? [] : $childFolders,
            'folderTree' => FolderPresenter::tree($folders),
            'currentFolder' => $currentFolder ? FolderPresenter::make($currentFolder, $user) : null,
            'breadcrumb' => $breadcrumb,
            'filters' => $this->getFilterValues($request, ['search', 'type', 'sort', 'direction', 'per_page', 'folder']),
            'types' => DocumentType::values(),
            'canCreate' => $user->can('create', [Document::class, $project]),
        ]);
    }

    // create a document inside a project. the team can always edit it; the client
    // only sees it when a team member says so. a client's own upload stays between
    // them and the team, and they cannot hide it from the team.
    public function store(Request $request, Project $project)
    {
        $this->authorize('create', [Document::class, $project]);

        $validated = $this->validateData($request);
        $isFile = $validated['type'] === DocumentType::File->value;
        $folder = $this->resolveFolder($request, $request->user(), $project);
        $client = $request->user()->isClient() ? DocumentPermission::None->value : ($validated['client'] ?? DocumentPermission::None->value);

        $document = $project->documents()->make([
            'created_by' => $request->user()->id,
            'folder_id' => $folder?->id,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'content' => $isFile ? null : ($validated['content'] ?? []),
        ]);
        $document->setGeneralAccess(['team' => DocumentPermission::Write->value, 'client' => $client]);
        $document->save();

        $this->attachFile($document, $request, $isFile);

        return $this->afterStore($document);
    }

    // create a personal document (no project): private to its creator.
    public function storePersonal(Request $request)
    {
        $this->authorize('create', Document::class);

        $validated = $this->validateData($request);
        $isFile = $validated['type'] === DocumentType::File->value;
        $folder = $this->resolveFolder($request, $request->user(), null);

        $document = Document::create([
            'project_id' => null,
            'folder_id' => $folder?->id,
            'created_by' => $request->user()->id,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'content' => $isFile ? null : ($validated['content'] ?? []),
        ]);

        $this->attachFile($document, $request, $isFile);

        return $this->afterStore($document);
    }

    public function show(Request $request, Document $document)
    {
        $this->authorize('view', $document);

        // writers open straight into the editor; viewers get the read-only page.
        if ($document->type === DocumentType::Rich && $request->user()->can('update', $document)) {
            return redirect()->route('documents.edit', $document);
        }

        $document->load(['creator', 'project', 'project.users:users.id', 'folder', 'invitees']);

        return Inertia::render('dashboard/documents/show', [
            'document' => DocumentPresenter::make($document, $request->user(), withContent: true),
            'invitableUsers' => $this->invitableUsers($document, $request->user()),
            'projectClients' => $this->projectClients($document),
            'tree' => $this->documentTree($document, $request->user()),
        ]);
    }

    public function edit(Request $request, Document $document)
    {
        $this->authorize('update', $document);

        $document->load(['creator', 'project', 'project.users:users.id', 'folder', 'invitees']);

        return Inertia::render('dashboard/documents/edit', [
            'document' => DocumentPresenter::make($document, $request->user(), withContent: true),
            'invitableUsers' => $this->invitableUsers($document, $request->user()),
            'projectClients' => $this->projectClients($document),
            'tree' => $this->documentTree($document, $request->user()),
        ]);
    }

    public function update(Request $request, Document $document)
    {
        $this->authorize('update', $document);

        $validated = $this->validateData($request, creating: false);

        $document->title = $validated['title'];

        if ($document->type === DocumentType::Rich) {
            $document->content = $validated['content'] ?? [];
        }

        $document->save();

        // saved silently: the editor shows its own indicator and autosaves often.
        return back();
    }

    // rename without touching content: lightweight title-only update for the
    // browser's rename action.
    public function rename(Request $request, Document $document)
    {
        $this->authorize('update', $document);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
        ]);

        $document->title = $validated['title'];
        $document->save();

        return back()->with('success', 'document.renamed');
    }

    // copy of the document in the same folder, owned by the duplicating user.
    // shares and the public flag are deliberately not copied.
    public function duplicate(Request $request, Document $document)
    {
        $this->authorize('duplicate', $document);

        $copy = $document->replicate(['uuid', 'file_path', 'is_public']);
        $copy->title = "{$document->title} (copy)";
        $copy->created_by = $request->user()->id;
        $copy->is_public = false;
        $copy->save();

        $this->copyFile($document, $copy);

        return back()->with('success', 'document.duplicated');
    }

    // soft delete: the document moves to the trash and is purged after 7 days.
    public function destroy(Document $document)
    {
        $this->authorize('delete', $document);

        $document->delete();

        return back()->with('success', 'document.deleted');
    }

    // move the document to another folder (or to the root with no folder).
    public function move(Request $request, Document $document)
    {
        $this->authorize('move', $document);

        $folder = $this->resolveFolder($request, $request->user(), $document->project);

        $document->folder_id = $folder?->id;
        $document->save();

        return back()->with('success', 'document.moved');
    }

    public function download(Document $document)
    {
        $this->authorize('view', $document);

        abort_unless($document->type === DocumentType::File, 404);

        $path = $document->getRawOriginal('file_path');
        abort_unless($path, 404);

        return Storage::disk(mediaPrivateDisk())->download($path, $document->file_name);
    }

    // share a document with a user. personal documents: an invite granting read or
    // write. project documents: an access override (none hides the document from a
    // member the matrix would otherwise allow).
    public function storeInvite(Request $request, Document $document)
    {
        $this->authorize('invite', $document);

        $allowed = $document->isPersonal()
            ? [DocumentPermission::Read->value, DocumentPermission::Write->value]
            : DocumentPermission::values();

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'permission' => ['required', Rule::in($allowed)],
        ]);

        // overrides on project documents only make sense for assigned members.
        if (! $document->isPersonal()
            && ! $document->project->users()->whereKey($validated['user_id'])->exists()) {
            throw ValidationException::withMessages(['user_id' => 'User is not a member of this project.']);
        }

        // the creator already owns the document; never add them as an invitee.
        if ((int) $validated['user_id'] !== $document->created_by) {
            $document->invitees()->syncWithoutDetaching([
                $validated['user_id'] => ['permission' => $validated['permission']],
            ]);
            $document->searchable();

            AuditLog::record('document.shared', $document, $this->auditLabel($document), [
                'user' => User::find($validated['user_id'])?->name,
                'permission' => $validated['permission'],
            ]);
        }

        return back()->with('success', 'document.invited');
    }

    // $user is the share target's raw id (kept unbound so Laravel does not try to
    // scope it to the document via a non-existent relation).
    public function destroyInvite(Document $document, string $user)
    {
        $this->authorize('invite', $document);

        $document->invitees()->detach($user);
        $document->searchable();

        AuditLog::record('document.unshared', $document, $this->auditLabel($document), ['user' => User::find($user)?->name]);

        return back()->with('success', 'document.uninvited');
    }

    // general access of a project document: what the project team and the client
    // get (none / read / write). per-user shares stay on top of it.
    public function updateAccess(Request $request, Document $document)
    {
        $this->authorize('changeAccess', $document);

        $validated = $request->validate([
            'team' => ['required', Rule::in(DocumentPermission::values())],
            'client' => ['required', Rule::in(DocumentPermission::values())],
        ]);

        $before = $document->generalAccess();
        $document->setGeneralAccess($validated);
        $document->save();

        AuditLog::record('document.access_changed', $document, $document->title, ['before' => $before, 'after' => $document->generalAccess()]);

        return back()->with('success', 'document.access_updated');
    }

    // toggle public sharing: when on, anyone with the link can view the document
    // without logging in. only the creator (or an admin on project documents) may set it.
    public function setPublic(Request $request, Document $document)
    {
        $this->authorize('manage', $document);

        $document->is_public = $request->boolean('is_public');
        $document->save();

        AuditLog::record($document->is_public ? 'document.public_on' : 'document.public_off', $document, $this->auditLabel($document));

        return back()->with('success', $document->is_public ? 'document.public_on' : 'document.public_off');
    }

    // public read-only view for non-authenticated users (link sharing). no auth; the
    // gate is the is_public flag only.
    public function publicShow(Document $document)
    {
        abort_unless($document->is_public, 404);

        $document->load('creator');

        return Inertia::render('documents/public', [
            'document' => [
                'title' => $document->title,
                'type' => $document->type->value,
                'content' => $document->type === DocumentType::Rich ? ($document->content ?? []) : null,
                'preview_url' => $document->type === DocumentType::File ? $document->previewUrl() : null,
                'download_url' => $document->type === DocumentType::File ? $document->downloadUrl() : null,
                'file_name' => $document->file_name,
                'mime_type' => $document->mime_type,
                'size' => $document->size,
                'creator' => $document->creator?->name,
                'updated_at' => $document->updated_at,
            ],
        ]);
    }

    // ------------------------------------------------------------------------------

    // resolves the optional folder input to a folder in the same scope as the
    // document: same project for project documents, the user's own personal
    // folders otherwise. rejects cross-scope targets.
    private function resolveFolder(Request $request, User $user, ?Project $project): ?Folder
    {
        $validated = $request->validate([
            'folder' => ['nullable', 'string', 'exists:folders,uuid'],
        ]);

        if (empty($validated['folder'])) {
            return null;
        }

        $folder = Folder::query()->where('uuid', $validated['folder'])->first();

        // personal scope: a folder of your own, or one shared with you to edit
        $sameScope = $project
            ? $folder->project_id === $project->id && $user->can('view', $folder)
            : ($folder->isPersonal() && (Folder::personalAccess($user)[$folder->id] ?? null) === DocumentPermission::Write);

        if (! $sameScope) {
            throw ValidationException::withMessages(['folder' => 'Folder does not belong to this scope.']);
        }

        return $folder;
    }

    // copies the stored file of a duplicated file document into the copy's own
    // media directory. the copy keeps the original name/mime/size metadata.
    private function copyFile(Document $source, Document $copy): void
    {
        $path = $source->getRawOriginal('file_path');

        if ($source->type !== DocumentType::File || ! $path) {
            return;
        }

        $target = $copy->mediaDir().'/'.basename($path);
        Storage::disk($copy->mediaDiskName())->copy($path, $target);

        $copy->file_path = $target;
        $copy->save();
    }

    private function attachFile(Document $document, Request $request, bool $isFile): void
    {
        if ($isFile && $request->hasFile('file')) {
            $document->setFile($request->file('file'));
            $document->save();
        }
    }

    // a written document opens straight into the editor; an upload returns to its list.
    private function afterStore(Document $document)
    {
        if ($document->type === DocumentType::Rich) {
            return redirect()->route('documents.edit', $document)->with('success', 'document.created');
        }

        $target = $document->isPersonal()
            ? route('documents.index', $document->folder ? ['folder' => $document->folder->uuid] : [])
            : route('projects.documents.index', array_filter([
                'project' => $document->project,
                'folder' => $document->folder?->uuid,
            ]));

        return redirect($target)->with('success', 'document.created');
    }

    // users the document can be shared with: everyone but the creator for personal
    // documents, assigned project members for project documents. deliberately
    // unpaginated - the share combobox needs the full set and teams are small.
    private function invitableUsers(Document $document, User $user): array
    {
        if (! $user->can('invite', $document)) {
            return [];
        }

        // personal documents: the people the viewer can find, never the whole
        // directory for a client. project documents: the project's members.
        $people = $document->isPersonal()
            ? $user->visiblePeople()
            : $document->project->users()->with('roles')->orderBy('name')->get(['users.id', 'users.name']);

        return $people
            ->reject(fn (User $invitable) => $invitable->id === $document->created_by)
            ->values()
            ->map(fn (User $invitable) => [
                'id' => $invitable->id,
                'name' => $invitable->name,
                'role' => $invitable->getRoleNames()->first(),
                'is_client' => $invitable->isClient(),
            ])
            ->all();
    }

    // private documents never reach the audit log by title
    private function auditLabel(Document $document): ?string
    {
        return $document->isPersonal() ? null : $document->title;
    }

    // the people who count as "the client" on the document's project, so the
    // share dialog can say exactly who a client setting reaches.
    private function projectClients(Document $document): array
    {
        if ($document->isPersonal()) {
            return [];
        }

        return $document->project->users()
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $member) => $member->isClient())
            ->map(fn (User $member) => ['id' => $member->id, 'name' => $member->name, 'avatar' => $member->avatar])
            ->values()
            ->all();
    }

    // folder + document tree shown in the editor/viewer side panel, scoped to the
    // document's context: the project's folders/docs for a project document, the
    // user's own personal folders/docs otherwise. only accessible documents appear.
    private function documentTree(Document $document, User $user): array
    {
        $folders = Folder::query()
            ->when(
                $document->isPersonal(),
                fn (Builder $q) => $q->whereNull('project_id')->where('created_by', $user->id),
                fn (Builder $q) => $q->where('project_id', $document->project_id)->accessibleBy($user),
            )
            ->orderBy('name')
            ->get(['id', 'uuid', 'name', 'parent_id', 'project_id', 'created_by']);

        $documents = Document::query()
            ->accessibleBy($user)
            ->when(
                $document->isPersonal(),
                fn (Builder $q) => $q->whereNull('project_id'),
                fn (Builder $q) => $q->where('project_id', $document->project_id),
            )
            ->orderBy('title')
            ->get(['id', 'uuid', 'title', 'type', 'folder_id', 'project_id', 'created_by']);

        return DocumentTreePresenter::tree($folders, $documents, $document->uuid);
    }

    private function validateData(Request $request, bool $creating = true): array
    {
        return $request->validate([
            'type' => [$creating ? 'required' : 'sometimes', Rule::in(DocumentType::values())],
            'title' => ['required', 'string', 'max:255'],
            'content' => ['nullable', 'array'],
            'file' => [
                Rule::requiredIf($creating && $request->input('type') === DocumentType::File->value),
                'file',
                'max:51200',
            ],
            'client' => ['nullable', Rule::in(DocumentPermission::values())],
        ]);
    }
}
