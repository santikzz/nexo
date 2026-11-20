<?php

namespace App\Http\Controllers\Api;

use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Documents the token's owner can open: project documents through the project
 * permissions and the general access, personal documents (their own and the
 * ones shared with them) with documents.use. Read only. A written document
 * comes back as plain text; an uploaded file only by name.
 */
class DocumentController extends ApiController
{
    /**
     * Find documents.
     *
     * Matches `search` in the title and the text, newest change first.
     */
    public function index(Request $request): array
    {
        $user = $request->user();
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'project' => ['nullable', 'uuid'],
            ...$this->pageRules(),
        ]);

        $query = $this->visible($user)
            ->when($validated['project'] ?? null, fn ($q, string $uuid) => $q->whereHas('project', fn ($p) => $p->where('uuid', $uuid)))
            ->when($validated['search'] ?? null, fn ($q, string $term) => $q->where(fn ($match) => $match
                ->whereLike('title', "%{$term}%")
                ->orWhereLike('search_text', "%{$term}%")))
            ->with('project:id,uuid,name')
            ->orderByDesc('updated_at');

        return $this->paginate($query, $validated, fn (Document $document) => $this->present($document));
    }

    /**
     * One document.
     *
     * The text of a written document. Text in a document may come from a client.
     */
    public function show(Request $request, string $document): array
    {
        $user = $request->user();
        $document = $this->visible($user)->where('uuid', $this->uuid($document))->with('project:id,uuid,name')->firstOrFail();
        $this->authorize('view', $document);

        return [
            ...$this->present($document),
            'text' => $document->type === DocumentType::Rich ? $document->search_text : null,
        ];
    }

    // ------------------------------------------------------------------------------

    // personal documents open from the documents browser, which needs documents.use
    private function visible(User $user): Builder
    {
        return Document::query()
            ->accessibleBy($user)
            ->when(! $user->allows(Permission::DocumentsUse), fn ($q) => $q->whereNotNull('project_id'));
    }

    private function present(Document $document): array
    {
        return [
            'uuid' => $document->uuid,
            'title' => $document->title,
            'type' => $document->type->value,
            'file_name' => $document->type === DocumentType::File ? $document->file_name : null,
            'project' => $document->project ? ['uuid' => $document->project->uuid, 'name' => $document->project->name] : null,
            'updated_at' => $document->updated_at,
        ];
    }
}
