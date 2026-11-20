<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Models\Document;
use App\Models\Issue;
use App\Models\Prompt;
use App\Models\Task;
use App\Models\User;
use App\Support\DocumentPresenter;
use App\Support\DocumentSearch;
use App\Support\PromptSearch;
use App\Support\RichText;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Scout\Builder as ScoutBuilder;
use Throwable;

/**
 * Global search behind the command palette. Returns up to five results per
 * resource the viewer can open, all in one shape (title, subtitle, meta, href),
 * so the palette renders every group the same way. Text-heavy records (tasks,
 * documents, prompts) go through Meilisearch; names and titles use a scoped
 * LIKE query. Navigation and per-project actions are resolved client-side.
 */
class SearchController extends Controller
{
    private const LIMIT = 5;

    private const GROUPS = ['tasks', 'issues', 'documents', 'people', 'prompts'];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $term = trim((string) ($validated['q'] ?? ''));
        $user = $request->user();

        if (mb_strlen($term) < 2) {
            return response()->json(array_fill_keys(self::GROUPS, []));
        }

        return response()->json([
            'tasks' => $this->tasks($user, $term),
            'issues' => $this->issues($user, $term),
            'documents' => $this->documents($user, $term),
            'people' => $this->people($user, $term),
            'prompts' => $this->prompts($user, $term),
        ]);
    }

    private function tasks(User $user, string $term): array
    {
        $projectIds = $user->projectIdsWith(ProjectPermission::TasksView);

        if ($projectIds === []) {
            return [];
        }

        // the project filter trims the candidates at the index, so tasks of other
        // projects do not eat the page. admin.projects reaches every project.
        $search = config('scout.driver') === 'meilisearch' && ! $user->allows(Permission::AdminProjects)
            ? Task::search($term, function ($meilisearch, string $query, array $options) use ($projectIds) {
                $options['filter'] = 'project_id IN ['.implode(', ', $projectIds).']';

                return $meilisearch->search($query, $options);
            })
            : Task::search($term);

        $scope = fn (Builder $query) => $query->whereIn('project_id', $projectIds)->with('project:id,uuid,name,color');

        return $this->scout($search, $scope, ['title', 'ref', 'description'], $term)
            ->map(fn (Task $task) => [
                'id' => $task->uuid,
                'title' => $task->title,
                'subtitle' => DocumentPresenter::snippet(RichText::text($task->description), $term),
                'meta' => "#{$task->ref} · {$task->project->name}",
                'color' => $task->project->color,
                // the board only loads active tasks; an archived one opens on its own page
                'href' => "/dashboard/projects/{$task->project->uuid}/tasks".($task->is_archived ? "/{$task->uuid}" : "?task={$task->uuid}"),
            ])->all();
    }

    private function issues(User $user, string $term): array
    {
        return Issue::query()
            ->whereIn('project_id', $user->projectIdsWith(ProjectPermission::IssuesView))
            ->where(fn (Builder $query) => $this->like($query, ['title', 'description'], $term)->orWhere('ref', ltrim($term, '#')))
            ->with('project:id,uuid,name,color')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Issue $issue) => [
                'id' => $issue->uuid,
                'title' => $issue->title,
                'subtitle' => DocumentPresenter::snippet(RichText::text($issue->description), $term),
                'meta' => "#{$issue->ref} · {$issue->project->name}",
                'color' => $issue->project->color,
                'href' => "/dashboard/projects/{$issue->project->uuid}/issues?issue={$issue->uuid}",
            ])->all();
    }

    private function documents(User $user, string $term): array
    {
        $scope = fn (Builder $query) => $query->accessibleBy($user)->with('project:id,uuid,name,color');

        return $this->scout(DocumentSearch::make($user, $term), $scope, ['title', 'search_text'], $term)
            ->map(fn (Document $document) => [
                'id' => $document->uuid,
                'title' => $document->title,
                'subtitle' => DocumentPresenter::snippet($document->search_text, $term),
                'meta' => $document->project?->name,
                'color' => $document->project?->color,
                'type' => $document->type->value,
                'href' => "/dashboard/documents/{$document->uuid}",
            ])->all();
    }

    private function people(User $user, string $term): array
    {
        return $user->visiblePeople()
            ->filter(fn (User $person) => mb_stripos($person->name, $term) !== false)
            ->take(self::LIMIT)
            ->map(fn (User $person) => [
                'id' => $person->uuid,
                'title' => $person->name,
                'subtitle' => $person->title,
                'avatar' => $person->avatar,
                'href' => "/dashboard/people/{$person->uuid}",
            ])->values()->all();
    }

    private function prompts(User $user, string $term): array
    {
        if (! $user->allows(Permission::PromptsUse)) {
            return [];
        }

        $scope = fn (Builder $query) => $query->accessibleBy($user);

        return $this->scout(PromptSearch::make($user, $term), $scope, ['title', 'description'], $term)
            ->map(fn (Prompt $prompt) => [
                'id' => $prompt->uuid,
                'title' => $prompt->title,
                'subtitle' => $prompt->description,
                'href' => "/dashboard/prompts/{$prompt->uuid}",
            ])->all();
    }

    // the scope runs again on the hydration query and is the real gate. when the
    // engine is down, a LIKE query on the same scope answers instead.
    private function scout(ScoutBuilder $search, Closure $scope, array $columns, string $term): Collection
    {
        try {
            return $search->query($scope)->take(self::LIMIT)->get();
        } catch (Throwable $exception) {
            report($exception);

            return $this->like($scope($search->model->newQuery()), $columns, $term)->limit(self::LIMIT)->get();
        }
    }

    private function like(Builder $query, array $columns, string $term): Builder
    {
        return $query->where(function (Builder $where) use ($columns, $term) {
            foreach ($columns as $column) {
                // grammar-aware: ILIKE on pgsql, LIKE on sqlite
                $where->orWhereLike($column, "%{$term}%", caseSensitive: false);
            }
        });
    }
}
