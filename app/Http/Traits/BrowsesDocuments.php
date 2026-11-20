<?php

namespace App\Http\Traits;

use App\Enums\DocumentType;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\User;
use App\Support\DocumentPresenter;
use App\Support\DocumentSearch;
use App\Support\FolderPresenter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Shared listing machinery for the project and global document browsers:
 * folder navigation context and the search-vs-browse document query. When a
 * search term is active the folder tree is ignored and results come from the
 * search index (flat, across everything the user may see).
 */
trait BrowsesDocuments
{
    private const DOCUMENT_SORTS = ['title', 'created_at', 'updated_at'];

    private function documentEagerLoads(): array
    {
        return [
            'creator',
            'folder:id,uuid,name',
            'project:id,uuid,name,color',
            'project.users:users.id',
            'invitees',
        ];
    }

    // resolves ?folder= against the accessible set: the current folder, its
    // breadcrumb (walked in memory over the preloaded set) and child folders.
    private function folderContext(Request $request, User $user, Collection $folders): array
    {
        $current = null;

        if ($request->filled('folder')) {
            $current = $folders->firstWhere('uuid', $request->input('folder'));
            abort_unless($current, 404);
        }

        $breadcrumb = [];
        $cursor = $current;

        for ($i = 0; $cursor !== null && $i <= Folder::MAX_DEPTH; $i++) {
            array_unshift($breadcrumb, ['uuid' => $cursor->uuid, 'name' => $cursor->name]);
            $cursor = $cursor->parent_id ? $folders->firstWhere('id', $cursor->parent_id) : null;
        }

        // at the root, a folder whose parent the viewer cannot see (a shared
        // subfolder of someone else's tree) shows as a root folder
        $visible = $folders->pluck('id')->all();
        $children = $folders
            ->filter(fn (Folder $folder) => $current
                ? $folder->parent_id === $current->id
                : ($folder->parent_id === null || ! in_array($folder->parent_id, $visible, true)))
            ->values()
            ->map(fn (Folder $folder) => FolderPresenter::make($folder, $user));

        return [$current, $breadcrumb, $children];
    }

    // paginated documents for the browser. search active → scout (flat, index
    // ranked), falling back to a plain LIKE query if the search engine is down
    // or the index is missing; otherwise the eloquent browse query scoped to
    // the current folder via $folderConstraint.
    private function browseDocuments(
        Request $request,
        User $user,
        ?int $projectId,
        callable $folderConstraint,
    ): LengthAwarePaginator {
        $search = trim((string) $request->input('search'));
        $type = $this->validatedType($request);
        $perPage = $this->getPaginationParams($request)['per_page'];

        if ($search !== '') {
            try {
                return $this->scoutSearch($request, $user, $projectId, $type, $perPage, $search);
            } catch (Throwable $exception) {
                report($exception);

                return $this->likeSearch($request, $user, $projectId, $perPage, $search);
            }
        }

        $query = Document::query()
            ->accessibleBy($user)
            ->when($projectId, fn (Builder $q) => $q->where('project_id', $projectId))
            ->with($this->documentEagerLoads());

        $folderConstraint($query);

        $query = $this->applyFilter($query, $request, 'type', 'type');
        $query = $this->applyDocumentSorting($query, $request);

        return $query->paginate($perPage)->withQueryString()
            ->through(fn (Document $document) => DocumentPresenter::make($document, $user));
    }

    // name is the drive-like default order; owner and project sort through a
    // correlated subquery on the related name so it stays portable (pg + sqlite).
    // title tiebreaks the relation sorts for a stable order.
    private function applyDocumentSorting(Builder $query, Request $request): Builder
    {
        $sort = $request->input('sort');
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        if ($sort === 'owner') {
            return $query
                ->orderBy(User::select('name')->whereColumn('users.id', 'documents.created_by'), $direction)
                ->orderBy('title');
        }

        if ($sort === 'project') {
            return $query
                ->orderBy(Project::select('name')->whereColumn('projects.id', 'documents.project_id'), $direction)
                ->orderBy('title');
        }

        return $this->applySorting($query, $request, self::DOCUMENT_SORTS, 'title', 'asc');
    }

    private function scoutSearch(Request $request, User $user, ?int $projectId, ?string $type, int $perPage, string $search): LengthAwarePaginator
    {
        $scout = DocumentSearch::make($user, $search, $projectId, $type);

        if (in_array($request->input('sort'), self::DOCUMENT_SORTS, true)) {
            $scout->orderBy($request->input('sort'), $request->input('direction') === 'asc' ? 'asc' : 'desc');
        }

        $scout->query(fn (Builder $query) => $query
            ->accessibleBy($user)
            ->when($projectId, fn (Builder $q) => $q->where('project_id', $projectId))
            ->when($type, fn (Builder $q) => $q->where('type', $type))
            ->with($this->documentEagerLoads()));

        return $scout->paginate($perPage)->withQueryString()
            ->through(fn (Document $document) => DocumentPresenter::make($document, $user, searchTerm: $search));
    }

    // degraded search path: same flat semantics as scout, LIKE over title and
    // the extracted text. no ranking, but search keeps working.
    private function likeSearch(Request $request, User $user, ?int $projectId, int $perPage, string $search): LengthAwarePaginator
    {
        $query = Document::query()
            ->accessibleBy($user)
            ->when($projectId, fn (Builder $q) => $q->where('project_id', $projectId))
            ->with($this->documentEagerLoads());

        $query = $this->applySearch($query, $request, ['title', 'search_text']);
        $query = $this->applyFilter($query, $request, 'type', 'type');
        $query = $this->applyDocumentSorting($query, $request);

        return $query->paginate($perPage)->withQueryString()
            ->through(fn (Document $document) => DocumentPresenter::make($document, $user, searchTerm: $search));
    }

    private function validatedType(Request $request): ?string
    {
        $type = $request->input('type');

        return in_array($type, DocumentType::values(), true) ? $type : null;
    }
}
