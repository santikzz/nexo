<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Support\DocumentPresenter;
use App\Support\FolderPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Trash for documents and folders. Items stay here for 7 days (purged by the
 * documents:purge-trash schedule) and can be restored or removed permanently.
 * Visibility mirrors the manage rule: your own items, plus project items for
 * admins - never another user's personal documents or folders. The listing
 * shows top-level entries only: items whose parent folder is also trashed are
 * restored or purged together with it.
 */
class DocumentTrashController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $documents = Document::onlyTrashed()
            ->where($this->manageable($user))
            ->where(fn (Builder $q) => $q->whereNull('folder_id')->orWhereHas('folder'))
            ->with(['creator', 'folder:id,uuid,name', 'project:id,uuid,name,color', 'project.users:users.id', 'invitees'])
            ->orderByDesc('deleted_at')
            ->get()
            ->map(fn (Document $document) => DocumentPresenter::make($document, $user));

        $folders = Folder::onlyTrashed()
            ->where($this->manageable($user))
            ->where(fn (Builder $q) => $q->whereNull('parent_id')->orWhereHas('parent'))
            ->with(['parent:id,uuid', 'project:id,uuid,name,color'])
            ->withCount(['children' => fn (Builder $q) => $q->withTrashed(), 'documents' => fn (Builder $q) => $q->withTrashed()])
            ->orderByDesc('deleted_at')
            ->get()
            ->map(fn (Folder $folder) => FolderPresenter::make($folder, $user));

        return Inertia::render('dashboard/documents/trash', [
            'documents' => $documents,
            'folders' => $folders,
        ]);
    }

    public function restore(Document $document)
    {
        $this->authorize('restore', $document);

        // restoring a single document out of a trashed folder lands it at the root
        if ($document->folder_id && $document->folder()->withTrashed()->first()?->trashed()) {
            $document->folder_id = null;
        }

        $document->restore();

        return back()->with('success', 'document.restored');
    }

    public function force(Document $document)
    {
        $this->authorize('forceDelete', $document);

        $document->forceDelete();

        return back()->with('success', 'document.purged');
    }

    // restore the folder together with everything that was trashed inside it.
    public function restoreFolder(Folder $folder)
    {
        $this->authorize('restore', $folder);

        DB::transaction(function () use ($folder) {
            // restore target gone or still trashed → reattach at the root
            $parent = $folder->parent()->withTrashed()->first();

            if (! $parent || $parent->trashed()) {
                $folder->parent_id = null;
                $folder->save();
            }

            $ids = $folder->subtreeIds(withTrashed: true);

            Folder::onlyTrashed()->whereIn('id', $ids)->restore();

            // per-model restores so the scout index picks each document back up
            Document::onlyTrashed()->whereIn('folder_id', $ids)->get()->each->restore();
        });

        return back()->with('success', 'folder.restored');
    }

    public function forceFolder(Folder $folder)
    {
        $this->authorize('forceDelete', $folder);

        DB::transaction(function () use ($folder) {
            $ids = $folder->subtreeIds(withTrashed: true);

            // per-model so media is purged; only documents the user may manage
            // disappear - the rest fall back to the trash root via the fk backstop.
            Document::onlyTrashed()
                ->whereIn('folder_id', $ids)
                ->where($this->manageable(request()->user()))
                ->get()
                ->each
                ->forceDelete();

            Folder::withTrashed()->whereIn('id', $ids)->forceDelete();
        });

        return back()->with('success', 'folder.purged');
    }

    // permanently delete everything in the viewer's trash.
    public function empty(Request $request)
    {
        $user = $request->user();

        DB::transaction(function () use ($user) {
            Document::onlyTrashed()->where($this->manageable($user))->get()->each->forceDelete();
            Folder::onlyTrashed()->where($this->manageable($user))->forceDelete();
        });

        return back()->with('success', 'document.trash_emptied');
    }

    // ------------------------------------------------------------------------------

    // SQL mirror of the manage policy rule: own items always; project items for
    // admins. another user's personal items never show up or get touched.
    private function manageable(User $user): callable
    {
        return function (Builder $query) use ($user) {
            $query->where('created_by', $user->id);

            if ($user->allows(Permission::AdminProjects)) {
                $query->orWhereNotNull('project_id');
            }
        };
    }
}
