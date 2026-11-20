<?php

namespace App\Support;

use App\Models\Prompt;
use App\Models\User;
use Laravel\Scout\Builder as ScoutBuilder;

/**
 * Builds the Scout query for prompt search. On Meilisearch a coarse access
 * filter (owner / shared member) trims the candidate set at the index; prompts
 * are private, so nobody skips the filter. The exact accessibleBy scope still
 * runs on the hydration query and is the real gate. Other engines (the database
 * driver in tests) skip the filter and rely on the hydration query alone.
 */
class PromptSearch
{
    public static function make(User $user, string $term): ScoutBuilder
    {
        if (config('scout.driver') !== 'meilisearch') {
            return Prompt::search($term);
        }

        $filter = "user_id = {$user->id} OR shared_with = {$user->id}";

        return Prompt::search($term, function ($meilisearch, string $query, array $options) use ($filter) {
            $options['filter'] = $filter;

            return $meilisearch->search($query, $options);
        });
    }
}
