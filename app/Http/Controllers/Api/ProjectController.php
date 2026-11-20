<?php

namespace App\Http\Controllers\Api;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;

class ProjectController extends ApiController
{
    /**
     * One project.
     *
     * The board columns (for `column_id`) and the active members (for
     * `assigned_to`), with the viewer's permissions in this project.
     */
    public function show(Request $request, string $project): array
    {
        $user = $request->user();
        $project = Project::query()->accessibleBy($user)->where('uuid', $this->uuid($project))->firstOrFail();

        return [
            'uuid' => $project->uuid,
            'name' => $project->name,
            'permissions' => $user->projectPermissions($project),
            'columns' => $project->taskColumns->map->present()->all(),
            'members' => $project->users()
                ->whereNotNull('accepted_at')
                ->orderBy('name')
                ->get()
                ->map(fn (User $member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'is_client' => $member->isClient(),
                ])
                ->all(),
        ];
    }
}
