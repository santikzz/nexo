<?php

namespace App\Support;

use App\Models\Folder;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Shapes folders for the documents browser: individual rows/cards and the flat
 * depth-first tree that feeds the move/create dialogs.
 */
class FolderPresenter
{
    public static function make(Folder $folder, User $user): array
    {
        $canShare = $user->can('share', $folder);

        return [
            'uuid' => $folder->uuid,
            'name' => $folder->name,
            'parent_uuid' => $folder->parent?->uuid,
            'is_personal' => $folder->isPersonal(),
            'project' => $folder->project ? [
                'uuid' => $folder->project->uuid,
                'name' => $folder->project->name,
                'color' => $folder->project->color,
            ] : null,
            'children_count' => $folder->children_count ?? 0,
            'documents_count' => $folder->documents_count ?? 0,
            'creator' => $folder->creator ? [
                'id' => $folder->creator->id,
                'name' => $folder->creator->name,
                'avatar' => $folder->creator->avatar,
            ] : null,
            // personal folders only: who it is shared with (owner view), or that it
            // was shared with the viewer by someone else
            'invitees' => $canShare && $folder->relationLoaded('invitees')
                ? $folder->invitees->map(fn (User $invitee) => [
                    'id' => $invitee->id,
                    'name' => $invitee->name,
                    'avatar' => $invitee->avatar,
                    'permission' => $invitee->pivot->permission,
                ])->values()
                : [],
            'shared_with_me' => $folder->isPersonal() && $folder->created_by !== $user->id,
            'can' => [
                'manage' => $user->can('update', $folder),
                'share' => $canShare,
            ],
            'updated_at' => $folder->updated_at,
            'deleted_at' => $folder->deleted_at,
        ];
    }

    // flat depth-first list of an accessible folder set, for indented dialogs. a
    // folder whose parent is not in the set (shared from someone else's tree)
    // starts at the top level.
    public static function tree(Collection $folders): array
    {
        $visible = $folders->pluck('id')->all();
        $byParent = $folders->groupBy(fn (Folder $folder) => in_array($folder->parent_id, $visible, true) ? $folder->parent_id : '');
        $result = [];

        $walk = function (?int $parentId, int $depth) use (&$walk, $byParent, &$result) {
            if ($depth > Folder::MAX_DEPTH) {
                return;
            }

            foreach ($byParent->get($parentId ?? '', collect()) as $folder) {
                $result[] = [
                    'uuid' => $folder->uuid,
                    'name' => $folder->name,
                    'depth' => $depth,
                    'project_uuid' => $folder->project?->uuid,
                ];

                $walk($folder->id, $depth + 1);
            }
        };

        $walk(null, 0);

        return $result;
    }
}
