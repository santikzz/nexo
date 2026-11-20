<?php

namespace App\Http\Controllers;

use App\Enums\DocumentPermission;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Folder management for the documents browser. Folders form a tree per scope
 * (project or personal) and are organizational only - documents keep their own
 * access rules. Deleting a folder trashes its entire subtree (folders and
 * documents); DocumentTrashController handles restore and permanent removal.
 */
class FolderController extends Controller
{
    public function store(Request $request, Project $project)
    {
        $this->authorize('create', [Folder::class, $project]);

        $validated = $this->validateData($request);
        $parent = $this->resolveParent($request->user(), $validated['parent'] ?? null, $project);

        Folder::create([
            'name' => $validated['name'],
            'parent_id' => $parent?->id,
            'project_id' => $project->id,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', 'folder.created');
    }

    public function storePersonal(Request $request)
    {
        $this->authorize('create', Folder::class);

        $validated = $this->validateData($request);
        $parent = $this->resolveParent($request->user(), $validated['parent'] ?? null, null);

        Folder::create([
            'name' => $validated['name'],
            'parent_id' => $parent?->id,
            'project_id' => null,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', 'folder.created');
    }

    // share a personal folder with one person (read or write), or change their level.
    // the level reaches every folder and document inside it.
    public function storeShare(Request $request, Folder $folder)
    {
        $this->authorize('share', $folder);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::in($request->user()->visiblePeople()->pluck('id'))],
            'permission' => ['required', Rule::in([DocumentPermission::Read->value, DocumentPermission::Write->value])],
        ]);

        if ((int) $validated['user_id'] === $folder->created_by) {
            throw ValidationException::withMessages(['user_id' => 'User is already the owner.']);
        }

        $folder->invitees()->syncWithoutDetaching([$validated['user_id'] => ['permission' => $validated['permission']]]);

        AuditLog::record('folder.shared', $folder, null, ['user' => User::find($validated['user_id'])?->name, 'permission' => $validated['permission']]);

        return back()->with('success', 'document.invited');
    }

    public function destroyShare(Folder $folder, string $user)
    {
        $this->authorize('share', $folder);

        $folder->invitees()->detach($user);

        AuditLog::record('folder.unshared', $folder, null, ['user' => User::find($user)?->name]);

        return back()->with('success', 'document.uninvited');
    }

    // rename and/or move. moving validates the new parent stays in the same
    // scope and would not create a cycle.
    public function update(Request $request, Folder $folder)
    {
        $this->authorize('update', $folder);

        $validated = $this->validateData($request, creating: false);

        if (array_key_exists('name', $validated)) {
            $folder->name = $validated['name'];
        }

        if ($request->has('parent')) {
            $parent = $this->resolveParent($request->user(), $validated['parent'] ?? null, $folder->project);

            if ($parent && $folder->wouldCycle($parent)) {
                throw ValidationException::withMessages(['parent' => 'Cannot move a folder into itself or its own subfolder.']);
            }

            $folder->parent_id = $parent?->id;
        }

        $folder->save();

        return back()->with('success', 'folder.updated');
    }

    // trash the folder and everything inside it (subtree of folders + documents).
    public function destroy(Folder $folder)
    {
        $this->authorize('delete', $folder);

        DB::transaction(function () use ($folder) {
            $ids = $folder->subtreeIds();

            // per-model deletes so the scout index drops each document
            Document::query()->whereIn('folder_id', $ids)->get()->each->delete();

            Folder::query()->whereIn('id', $ids)->delete();
        });

        return back()->with('success', 'folder.deleted');
    }

    // ------------------------------------------------------------------------------

    // resolves the optional parent uuid within the same scope: same project for
    // project folders, the user's own personal folders otherwise. enforces the
    // nesting depth cap.
    private function resolveParent(User $user, ?string $uuid, ?Project $project): ?Folder
    {
        if (! $uuid) {
            return null;
        }

        $parent = Folder::query()->where('uuid', $uuid)->first();

        if (! $parent) {
            throw ValidationException::withMessages(['parent' => 'Parent folder not found.']);
        }

        // personal scope: a folder of your own, or one shared with you to edit
        $sameScope = $project
            ? $parent->project_id === $project->id && $user->can('view', $parent)
            : ($parent->isPersonal() && (Folder::personalAccess($user)[$parent->id] ?? null) === DocumentPermission::Write);

        if (! $sameScope) {
            throw ValidationException::withMessages(['parent' => 'Parent folder does not belong to this scope.']);
        }

        if ($parent->depth() + 1 >= Folder::MAX_DEPTH) {
            throw ValidationException::withMessages(['parent' => 'Maximum folder depth reached.']);
        }

        return $parent;
    }

    private function validateData(Request $request, bool $creating = true): array
    {
        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'parent' => ['nullable', 'string'],
        ]);
    }
}
