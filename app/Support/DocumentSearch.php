<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use Laravel\Scout\Builder as ScoutBuilder;

/**
 * Builds the Scout query for document search. On Meilisearch a coarse access
 * filter (project membership / authorship / shares) trims the candidate set at
 * the index, so other users' documents cannot eat the result page; the exact
 * accessibleBy scope still runs on the hydration query and is the real gate.
 * Other engines (the database driver in tests) skip the filter entirely and
 * rely on the hydration query alone.
 */
class DocumentSearch
{
    public static function make(User $user, string $term, ?int $projectId = null, ?string $type = null): ScoutBuilder
    {
        if (config('scout.driver') !== 'meilisearch') {
            return Document::search($term);
        }

        $filter = self::accessFilter($user, $projectId, $type);

        return Document::search($term, function ($meilisearch, string $query, array $options) use ($filter) {
            $options['filter'] = $filter;

            return $meilisearch->search($query, $options);
        });
    }

    private static function accessFilter(User $user, ?int $projectId, ?string $type): string
    {
        if ($projectId !== null) {
            $access = "project_id = {$projectId}";
        } elseif ($user->allows(Permission::AdminProjects)) {
            $folderIds = array_keys(Folder::personalAccess($user));
            $access = "project_id IS NOT NULL OR created_by = {$user->id} OR shared_with = {$user->id}"
                .($folderIds !== [] ? ' OR folder_id IN ['.implode(', ', $folderIds).']' : '');
        } else {
            $clauses = ["created_by = {$user->id}", "shared_with = {$user->id}"];
            $projectIds = $user->projects()->pluck('projects.id');
            $folderIds = array_keys(Folder::personalAccess($user));

            if ($projectIds->isNotEmpty()) {
                $clauses[] = 'project_id IN ['.$projectIds->implode(', ').']';
            }

            if ($folderIds !== []) {
                $clauses[] = 'folder_id IN ['.implode(', ', $folderIds).']';
            }

            $access = implode(' OR ', $clauses);
        }

        // $type is validated against DocumentType::values() before it gets here
        return $type ? "({$access}) AND type = '{$type}'" : $access;
    }
}
