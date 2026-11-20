<?php

use App\Jobs\GenerateMonthlySnapshots;
use App\Models\ManualTimeEntry;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimesheetSnapshot;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->guest = User::factory()->create();
    $this->guest->assignRole('guest');

    $this->projectA = Project::factory()->create();
    $this->projectB = Project::factory()->create();
    $this->projectA->users()->sync([$this->member->id]);

    $this->task = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'assigned_to' => $this->member->id,
        'estimated_hours' => 5,
    ]);
});

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get('/dashboard/timesheet')->assertRedirect('/login');
});

test('admins and members can view the timesheet', function () {
    $this->actingAs($this->admin)->get('/dashboard/timesheet')->assertOk();
    $this->actingAs($this->member)->get('/dashboard/timesheet')->assertOk();
});

test('guest role cannot view the timesheet', function () {
    $this->actingAs($this->guest)->get('/dashboard/timesheet')->assertForbidden();
});

// ---------------------------------------------------------------------------
// logging time
// ---------------------------------------------------------------------------

test('a member can log time on a task of an assigned project', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/{$this->task->uuid}/time", [
            'minutes' => 210,
            'spent_on' => now()->toDateString(),
            'note' => 'worked on the api',
        ])
        ->assertRedirect();

    $entry = TimeEntry::first();
    expect($entry)->not->toBeNull();
    expect($entry->minutes)->toBe(210);
    expect($entry->user_id)->toBe($this->member->id);
    expect($entry->task_id)->toBe($this->task->id);
});

test('logged entries aggregate into the task real hours', function () {
    TimeEntry::factory()->create(['task_id' => $this->task->id, 'user_id' => $this->member->id, 'minutes' => 120]);
    TimeEntry::factory()->create(['task_id' => $this->task->id, 'user_id' => $this->member->id, 'minutes' => 90]);

    $sum = (int) $this->task->timeEntries()->sum('minutes');
    expect($sum)->toBe(210);
});

test('a member cannot log time on a task of an unassigned project', function () {
    $foreign = Task::factory()->create(['project_id' => $this->projectB->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectB->uuid}/tasks/{$foreign->uuid}/time", [
            'minutes' => 60,
            'spent_on' => now()->toDateString(),
        ])
        ->assertForbidden();
});

test('logging validates minutes and date', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/{$this->task->uuid}/time", [
            'minutes' => 0,
            'spent_on' => 'not-a-date',
        ])
        ->assertSessionHasErrors(['minutes', 'spent_on']);
});

test('only the author or an admin can delete a time entry', function () {
    $entry = TimeEntry::factory()->create(['task_id' => $this->task->id, 'user_id' => $this->member->id]);

    $other = User::factory()->create();
    $other->assignRole('member');
    $this->projectA->users()->attach($other->id);

    $this->actingAs($other)
        ->delete("/dashboard/projects/{$this->projectA->uuid}/tasks/{$this->task->uuid}/time/{$entry->uuid}")
        ->assertForbidden();

    $this->actingAs($this->member)
        ->delete("/dashboard/projects/{$this->projectA->uuid}/tasks/{$this->task->uuid}/time/{$entry->uuid}")
        ->assertRedirect();

    expect(TimeEntry::find($entry->id))->toBeNull();
});

// ---------------------------------------------------------------------------
// month attribution (the reason for a per-day log)
// ---------------------------------------------------------------------------

test('the current month is computed live; past months read snapshots', function () {
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 240,
        'spent_on' => now()->toDateString(),
    ]);
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 180,
        'spent_on' => now()->subMonthNoOverflow()->toDateString(),
    ]);

    $thisMonth = now()->format('Y-m');
    $lastMonth = now()->subMonthNoOverflow()->format('Y-m');

    // current month: live from time_entries
    $current = $this->actingAs($this->admin)
        ->getJson("/dashboard/timesheet/{$this->member->uuid}?month={$thisMonth}")
        ->assertOk()
        ->json();

    expect($current['tasks'])->toHaveCount(1);
    expect($current['tasks'][0]['actual_hours'])->toEqual(4);
    expect($current['tasks'][0]['estimated_hours'])->toEqual(5);

    // past month with no snapshot yet: empty
    $this->actingAs($this->admin)
        ->getJson("/dashboard/timesheet/{$this->member->uuid}?month={$lastMonth}")
        ->assertOk()
        ->assertJsonCount(0, 'tasks');

    // freeze last month, then the detail reads from the frozen snapshot
    GenerateMonthlySnapshots::dispatchSync(now()->subMonthNoOverflow()->startOfMonth());

    $previous = $this->actingAs($this->admin)
        ->getJson("/dashboard/timesheet/{$this->member->uuid}?month={$lastMonth}")
        ->assertOk()
        ->json();

    expect($previous['tasks'][0]['actual_hours'])->toEqual(3);
});

test('the index shows live current-month totals', function () {
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 360,
        'spent_on' => now()->toDateString(),
    ]);

    $this->actingAs($this->admin)
        ->get('/dashboard/admin/timesheets')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/timesheet/index')
            ->where('scope', 'all')
            ->where('currentMonth', now()->format('Y-m'))
            ->where('canViewPricing', true)
            ->has('live')
        );
});

// ---------------------------------------------------------------------------
// pricing visibility + member scoping
// ---------------------------------------------------------------------------

test('admins see pricing fields, members never do', function () {
    $this->member->update(['price_per_hour' => 50, 'currency' => 'USD']);
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 120,
        'spent_on' => now()->toDateString(),
    ]);

    $this->actingAs($this->admin)
        ->get('/dashboard/admin/timesheets')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canViewPricing', true)
            ->where('live', fn ($live) => collect($live)->every(fn ($row) => array_key_exists('price_per_hour', $row)))
        );

    $this->actingAs($this->member)
        ->get('/dashboard/timesheet')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canViewPricing', false)
            ->where('live', fn ($live) => collect($live)->every(fn ($row) => ! array_key_exists('price_per_hour', $row)))
        );

    // pricing must also be absent from the detail endpoint for members
    $detail = $this->actingAs($this->member)
        ->getJson("/dashboard/timesheet/{$this->member->uuid}")
        ->assertOk()
        ->json();

    expect($detail['pricing'])->toBeNull();
});

test('a member only sees their own hours, never a teammate\'s', function () {
    $teammate = User::factory()->create();
    $teammate->assignRole('member');
    $this->projectA->users()->attach($teammate->id);

    $this->actingAs($this->member)
        ->get('/dashboard/timesheet')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('scope', 'mine')
            ->where('live', fn ($live) => collect($live)->pluck('name')->all() === [$this->member->name]));

    $this->actingAs($this->member)->getJson("/dashboard/timesheet/{$teammate->uuid}")->assertForbidden();
    $this->actingAs($this->member)->get('/dashboard/admin/timesheets')->assertForbidden();
});

test('admin.timesheets sees everyone\'s hours without rates, admin.invoices adds them', function () {
    App\Models\Role::create(['name' => 'hours', 'feature_permissions' => ['admin.timesheets']]);
    $supervisor = User::factory()->create();
    $supervisor->assignRole('hours');
    $this->member->update(['price_per_hour' => 50, 'currency' => 'USD']);

    $this->actingAs($supervisor)
        ->get('/dashboard/admin/timesheets')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canViewPricing', false)
            ->where('live', fn ($live) => collect($live)->pluck('name')->contains($this->member->name)
                && collect($live)->every(fn ($row) => ! array_key_exists('price_per_hour', $row))));

    $detail = $this->actingAs($supervisor)->getJson("/dashboard/timesheet/{$this->member->uuid}")->assertOk()->json();
    expect($detail['pricing'])->toBeNull();
});

test('a member sees all of their own hours, in every project', function () {
    // a shared-project entry and a foreign-project entry for the same user
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 120,
        'spent_on' => now()->toDateString(),
    ]);
    $foreignTask = Task::factory()->create(['project_id' => $this->projectB->id]);
    TimeEntry::factory()->create([
        'task_id' => $foreignTask->id,
        'user_id' => $this->member->id,
        'minutes' => 300,
        'spent_on' => now()->toDateString(),
    ]);

    $detail = $this->actingAs($this->member)
        ->getJson("/dashboard/timesheet/{$this->member->uuid}")
        ->assertOk()
        ->json();

    // their own work counts wherever it happened
    expect($detail['tasks'])->toHaveCount(2);
    expect(collect($detail['tasks'])->sum('actual_hours'))->toEqual(7);
});

test('a member with no projects sees only their own empty row', function () {
    $loner = User::factory()->create();
    $loner->assignRole('member');

    $this->actingAs($loner)
        ->get('/dashboard/timesheet')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('live', fn ($live) => count($live) === 1 && (float) $live[0]['actual_hours'] === 0.0));
});

// ---------------------------------------------------------------------------
// snapshots: the immutable monthly history
// ---------------------------------------------------------------------------

test('the snapshot job freezes monthly totals and is idempotent', function () {
    $this->member->update(['price_per_hour' => 50, 'currency' => 'USD']);
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 120,
        'spent_on' => now()->startOfMonth()->toDateString(),
    ]);

    GenerateMonthlySnapshots::dispatchSync(now()->startOfMonth());

    $snapshot = TimesheetSnapshot::where('user_id', $this->member->id)->first();
    expect($snapshot)->not->toBeNull();
    expect($snapshot->actual_minutes)->toBe(120);
    expect((float) $snapshot->price_per_hour)->toBe(50.0);
    expect((float) $snapshot->total_cost)->toBe(100.0);

    // rerunning the same month overwrites, never duplicates
    GenerateMonthlySnapshots::dispatchSync(now()->startOfMonth());
    expect(TimesheetSnapshot::where('user_id', $this->member->id)->count())->toBe(1);
});

test('users with no worked time are not snapshotted', function () {
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 90,
        'spent_on' => now()->startOfMonth()->toDateString(),
    ]);

    GenerateMonthlySnapshots::dispatchSync(now()->startOfMonth());

    // the member worked; the admin did not
    expect(TimesheetSnapshot::where('user_id', $this->member->id)->exists())->toBeTrue();
    expect(TimesheetSnapshot::where('user_id', $this->admin->id)->exists())->toBeFalse();

    // if all their time is removed, a rerun drops the stale row
    TimeEntry::query()->delete();
    GenerateMonthlySnapshots::dispatchSync(now()->startOfMonth());
    expect(TimesheetSnapshot::where('user_id', $this->member->id)->exists())->toBeFalse();
});

test('snapshots are immutable to later edits and deletions', function () {
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 120,
        'spent_on' => now()->startOfMonth()->toDateString(),
    ]);

    GenerateMonthlySnapshots::dispatchSync(now()->startOfMonth());

    // mutate the world after the snapshot
    $this->member->update(['price_per_hour' => 999]);
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 300,
        'spent_on' => now()->startOfMonth()->toDateString(),
    ]);
    $this->task->delete();

    $snapshot = TimesheetSnapshot::where('user_id', $this->member->id)->first();
    expect($snapshot->actual_minutes)->toBe(120);
    expect($snapshot->price_per_hour)->toBeNull();          // was null when frozen
    expect($snapshot->details['tasks'])->toHaveCount(1);    // deleted task still in history
});

test('a snapshot survives deletion of its user', function () {
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 60,
        'spent_on' => now()->startOfMonth()->toDateString(),
    ]);

    GenerateMonthlySnapshots::dispatchSync(now()->startOfMonth());
    $name = $this->member->name;

    $this->member->delete();

    $snapshot = TimesheetSnapshot::where('user_name', $name)->first();
    expect($snapshot)->not->toBeNull();
    expect($snapshot->user_id)->toBeNull();
});

test('the snapshot command generates rows for the given month', function () {
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 60,
        'spent_on' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
    ]);

    $month = now()->subMonthNoOverflow()->format('Y-m');
    $period = now()->subMonthNoOverflow()->startOfMonth()->toDateString();

    $this->artisan('timesheet:snapshot', ['month' => $month])->assertSuccessful();

    expect(TimesheetSnapshot::where('period', $period)->exists())->toBeTrue();
});

test('admin history reads frozen snapshot rows with pricing', function () {
    $this->member->update(['price_per_hour' => 40, 'currency' => 'USD']);
    TimeEntry::factory()->create([
        'task_id' => $this->task->id,
        'user_id' => $this->member->id,
        'minutes' => 120,
        'spent_on' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
    ]);

    GenerateMonthlySnapshots::dispatchSync(now()->subMonthNoOverflow()->startOfMonth());
    $month = now()->subMonthNoOverflow()->format('Y-m');

    $this->actingAs($this->admin)
        ->get("/dashboard/admin/timesheets?month={$month}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('month', $month)
            ->where('history', fn ($history) => collect($history)
                ->contains(fn ($row) => $row['name'] === $this->member->name && (float) $row['total_cost'] === 80.0))
        );
});

// ---------------------------------------------------------------------------
// manual (task-less) entries
// ---------------------------------------------------------------------------

test('a user can log a manual entry from the timesheet', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/timesheet/entries', [
            'minutes' => 90,
            'spent_on' => now()->toDateString(),
            'description' => 'ops meeting',
        ])
        ->assertRedirect();

    $entry = ManualTimeEntry::first();
    expect($entry)->not->toBeNull();
    expect($entry->user_id)->toBe($this->admin->id);
    expect($entry->minutes)->toBe(90);
});

test('logging a manual entry validates its fields', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/timesheet/entries', [
            'minutes' => 0,
            'spent_on' => 'not-a-date',
            'description' => '',
        ])
        ->assertSessionHasErrors(['minutes', 'spent_on', 'description']);
});

test('only the owner can delete a manual entry', function () {
    $entry = ManualTimeEntry::factory()->create(['user_id' => $this->admin->id]);

    $this->actingAs($this->member)
        ->delete("/dashboard/timesheet/entries/{$entry->uuid}")
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->delete("/dashboard/timesheet/entries/{$entry->uuid}")
        ->assertRedirect();

    expect(ManualTimeEntry::find($entry->id))->toBeNull();
});

test('a member sees their own manual entries but never a teammate\'s', function () {
    $teammate = User::factory()->create();
    $teammate->assignRole('member');
    $this->projectA->users()->attach($teammate->id);

    ManualTimeEntry::factory()->create([
        'user_id' => $this->member->id,
        'minutes' => 120,
        'spent_on' => now()->toDateString(),
        'description' => 'my research',
    ]);
    ManualTimeEntry::factory()->create([
        'user_id' => $teammate->id,
        'minutes' => 60,
        'spent_on' => now()->toDateString(),
        'description' => 'their research',
    ]);

    // own row: manual entries are visible
    $own = $this->actingAs($this->member)
        ->getJson("/dashboard/timesheet/{$this->member->uuid}")
        ->assertOk()
        ->json();
    expect($own['manual'])->toHaveCount(1);
    expect($own['manual'][0]['actual_hours'])->toEqual(2);

    // a teammate's row is not theirs to open
    $this->actingAs($this->member)
        ->getJson("/dashboard/timesheet/{$teammate->uuid}")
        ->assertForbidden();
});

test('admins see every user\'s manual entries', function () {
    ManualTimeEntry::factory()->create([
        'user_id' => $this->member->id,
        'minutes' => 120,
        'spent_on' => now()->toDateString(),
        'description' => 'research',
    ]);

    $adminDetail = $this->actingAs($this->admin)
        ->getJson("/dashboard/timesheet/{$this->member->uuid}")
        ->assertOk()
        ->json();

    expect($adminDetail['manual'])->toHaveCount(1);
    expect($adminDetail['manual'][0]['actual_hours'])->toEqual(2);
});

test('a member sees their own manual hours in the live summary', function () {
    ManualTimeEntry::factory()->create([
        'user_id' => $this->member->id,
        'minutes' => 180,
        'spent_on' => now()->toDateString(),
        'description' => 'admin work',
    ]);

    $this->actingAs($this->member)
        ->get('/dashboard/timesheet')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('live', fn ($live) => collect($live)
            ->contains(fn ($row) => $row['name'] === $this->member->name && (float) $row['actual_hours'] === 3.0)));
});

test('manual entries are frozen into snapshots and counted in the cost', function () {
    $this->member->update(['price_per_hour' => 10, 'currency' => 'USD']);
    ManualTimeEntry::factory()->create([
        'user_id' => $this->member->id,
        'minutes' => 180,
        'spent_on' => now()->startOfMonth()->toDateString(),
        'description' => 'admin work',
    ]);

    GenerateMonthlySnapshots::dispatchSync(now()->startOfMonth());

    $snapshot = TimesheetSnapshot::where('user_id', $this->member->id)->first();
    expect($snapshot)->not->toBeNull();
    expect($snapshot->actual_minutes)->toBe(180);
    expect((float) $snapshot->total_cost)->toBe(30.0);
    expect($snapshot->details['manual'])->toHaveCount(1);
});
