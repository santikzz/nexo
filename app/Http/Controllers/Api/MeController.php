<?php

namespace App\Http\Controllers\Api;

use App\Models\Project;
use Illuminate\Http\Request;

class MeController extends ApiController
{
    /**
     * Who the token acts as.
     *
     * The user, the token's access, today's date in the user's time zone, the
     * global permissions and every project the user can open with their project
     * permissions. Call this first.
     */
    public function show(Request $request): array
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'timezone' => $user->timezone,
            ],
            'token' => [
                'name' => $token->name,
                'write' => $user->tokenCan('write'),
                'expires_at' => $token->expires_at,
            ],
            'today' => now($user->timezone ?: config('app.timezone'))->toDateString(),
            'permissions' => $user->featurePermissions(),
            'projects' => Project::query()
                ->accessibleBy($user)
                ->orderBy('name')
                ->get()
                ->map(fn (Project $project) => [
                    'uuid' => $project->uuid,
                    'name' => $project->name,
                    'permissions' => $user->projectPermissions($project),
                ])
                ->all(),
        ];
    }
}
