<?php

namespace Database\Seeders;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        $memberOne = User::where('email', 'member@member.com')->first();
        $clientOne = User::where('email', 'guest@guest.com')->first();
        $otherMembers = User::role('member')->whereKeyNot($memberOne->id)->get();
        $otherGuests = User::role('guest')->whereKeyNot($clientOne->id)->get();

        // syncUsers always keeps every admin attached, so admins can be assigned tasks.
        $appDev1 = Project::create([
            'name' => 'App Dev 1',
            'description' => 'First application project.',
            'status' => ProjectStatus::Active,
        ]);
        $appDev1->syncUsers([$memberOne->id, $clientOne->id, ...$otherMembers->take(1)->pluck('id')->all()]);

        $appDev2 = Project::create([
            'name' => 'App Dev 2',
            'description' => 'Second application project.',
            'status' => ProjectStatus::Active,
        ]);
        $appDev2->syncUsers([...$otherMembers->pluck('id')->all(), ...$otherGuests->pluck('id')->all()]);

        $marketing = Project::create([
            'name' => 'Marketing Site',
            'description' => 'Company marketing website.',
            'status' => ProjectStatus::OnHold,
        ]);
        $marketing->syncUsers([$memberOne->id, ...$otherMembers->take(2)->pluck('id')->all()]);
    }
}
