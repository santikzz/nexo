<?php

namespace App\Policies;

use App\Enums\DocumentPermission;
use App\Models\Prompt;
use App\Models\User;

/**
 * Prompts are private to their owner, who shares them per person: read (use and
 * copy) or write (also edit). Only the owner deletes a prompt or changes who has
 * access. Nobody else sees a prompt, administrators included.
 */
class PromptPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Prompt $prompt): bool
    {
        return $prompt->user_id === $user->id || $this->shareFor($user, $prompt) !== null;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Prompt $prompt): bool
    {
        return $prompt->user_id === $user->id || $this->shareFor($user, $prompt) === DocumentPermission::Write->value;
    }

    public function delete(User $user, Prompt $prompt): bool
    {
        return $prompt->user_id === $user->id;
    }

    public function share(User $user, Prompt $prompt): bool
    {
        return $prompt->user_id === $user->id;
    }

    // the viewer's share level, from the eager-loaded members when present
    private function shareFor(User $user, Prompt $prompt): ?string
    {
        $member = $prompt->relationLoaded('members')
            ? $prompt->members->firstWhere('id', $user->id)
            : $prompt->members()->whereKey($user->id)->first();

        return $member?->pivot->permission;
    }
}
