<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\TimesheetCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The profile pages. Everyone sees the people they work with
 * (User::visiblePeople); a profile shows the public part to them and the
 * private part (email, every project, hours, rate) only to the person
 * themselves or to whoever manages that area.
 */
class PeopleController extends Controller
{
    public function __construct(private TimesheetCalculator $calculator) {}

    public function show(Request $request, User $user)
    {
        $viewer = $request->user();
        abort_unless($viewer->canSee($user), 404);

        $self = $viewer->is($user);
        $seeAccount = $self || $viewer->allows(Permission::AdminUsers);
        $seeHours = ($self && $viewer->allows(Permission::TimesheetView)) || $viewer->allows(Permission::AdminTimesheets);
        $seeRate = $viewer->allows(Permission::AdminInvoices) && ! $user->isClient();

        $month = Carbon::now()->startOfMonth();
        $hours = $seeHours ? $this->calculator->summary($user, $month, null, true) : null;
        $workedHours = $hours ? round($hours['actual_minutes'] / 60, 2) : null;
        $rate = $user->price_per_hour !== null ? (float) $user->price_per_hour : null;

        return Inertia::render('dashboard/people/show', [
            'person' => [
                'uuid' => $user->uuid,
                'name' => $user->name,
                'avatar' => $user->avatar,
                'title' => $user->title,
                'pronouns' => $user->pronouns,
                'bio' => $user->bio,
                'timezone' => $user->timezone,
                'links' => $user->links ?? [],
                'banner_color' => $user->banner_color,
                'banner' => $user->banner,
                'is_client' => $user->isClient(),
                'roles' => $this->roles($user),
                'member_since' => $user->accepted_at ?? $user->created_at,
                // projects both people are in: what the viewer may know they share
                'shared_projects' => $this->projects($user->projects()->whereIn('projects.id', Project::accessibleBy($viewer)->select('projects.id'))),
                'email' => $seeAccount ? $user->email : null,
                'projects' => $seeAccount ? $this->projects($user->projects()) : null,
                'last_active_at' => $seeAccount ? $user->last_active_at : null,
                'hours' => $hours ? [
                    'month' => $month->format('Y-m'),
                    'worked' => $workedHours,
                    'estimated' => $hours['estimated_hours'],
                ] : null,
                'billing' => $seeRate && $hours ? [
                    'rate' => $rate,
                    'currency' => $user->currency,
                    'amount' => $rate !== null ? round($rate * $workedHours, 2) : null,
                ] : null,
            ],
            'can' => [
                'edit_profile' => $self,
                'manage' => ! $self && $viewer->can('update', $user),
                'see_hours_detail' => $seeHours,
            ],
        ]);
    }

    // ------------------------------------------------------------------------------

    private function roles(User $user): array
    {
        return $user->roles->sortBy('name')->map(fn (Role $role) => ['name' => $role->name, 'color' => $role->color])->values()->all();
    }

    private function projects($query): array
    {
        return $query->orderBy('name')
            ->get(['projects.id', 'projects.uuid', 'projects.name', 'projects.color'])
            ->map(fn (Project $project) => ['uuid' => $project->uuid, 'name' => $project->name, 'color' => $project->color])
            ->all();
    }
}
