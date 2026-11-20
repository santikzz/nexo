<?php

namespace App\Http\Controllers;

use App\Enums\DocumentType;
use App\Http\Traits\BrowsesDocuments;
use App\Http\Traits\HasTableFilters;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Support\FolderPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Cross-project documents browser, scoped to what the viewer can access: their
 * personal folders and documents (plus ones shared with them) and project
 * documents/folders the visibility rules expose. The root shows root-level
 * items; documents shared with the viewer always surface at their root, since
 * the owner's folder tree is not visible to them. Searching flattens results
 * across everything accessible. Projects the viewer may author in are passed so
 * the "new document" action can target a project.
 */
class GlobalDocumentController extends Controller
{
    use BrowsesDocuments;
    use HasTableFilters;

    public function index(Request $request)
    {
        $user = $request->user();

        $folders = Folder::query()
            ->accessibleBy($user)
            ->with(['parent:id,uuid', 'project:id,uuid,name,color', 'creator', 'invitees'])
            ->withCount(['children', 'documents' => fn (Builder $q) => $q->accessibleBy($user)])
            ->orderBy('name')
            ->get();

        [$currentFolder, $breadcrumb, $childFolders] = $this->folderContext($request, $user, $folders);

        $searching = $request->filled('search');

        $documents = $this->browseDocuments($request, $user, null, function (Builder $query) use ($currentFolder, $user, $folders) {
            if ($currentFolder) {
                $query->where('folder_id', $currentFolder->id);

                return;
            }

            // root: unfiled documents, plus documents shared with the viewer one by
            // one when the owner filed them in a folder the viewer cannot see.
            $visibleFolders = $folders->pluck('id')->all();
            $query->where(function (Builder $q) use ($user, $visibleFolders) {
                $q->whereNull('folder_id')
                    ->orWhere(fn (Builder $shared) => $shared
                        ->whereNull('project_id')
                        ->where('created_by', '!=', $user->id)
                        ->whereNotIn('folder_id', $visibleFolders));
            });
        });

        $projects = Project::accessibleBy($user)
            ->orderBy('name')
            ->get(['id', 'uuid', 'name'])
            ->filter(fn (Project $project) => $user->can('create', [Document::class, $project]))
            ->map(fn (Project $project) => ['uuid' => $project->uuid, 'name' => $project->name])
            ->values();

        return Inertia::render('dashboard/documents/index', [
            'documents' => $documents,
            'folders' => $searching ? [] : $childFolders,
            'folderTree' => FolderPresenter::tree($folders),
            'currentFolder' => $currentFolder ? FolderPresenter::make($currentFolder, $user) : null,
            'breadcrumb' => $breadcrumb,
            'filters' => $this->getFilterValues($request, ['search', 'type', 'sort', 'direction', 'per_page', 'folder']),
            'types' => DocumentType::values(),
            'projects' => $projects,
            // people a personal folder can be shared with
            'invitableUsers' => $user->visiblePeople()
                ->reject(fn ($person) => $person->id === $user->id)
                ->map(fn ($person) => ['id' => $person->id, 'name' => $person->name, 'is_client' => $person->isClient()])
                ->values(),
        ]);
    }
}
