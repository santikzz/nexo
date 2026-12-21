<?php

use App\Enums\ProjectPermission;
use App\Models\BrandProfile;
use App\Models\Project;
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

    $this->project = Project::factory()->create();
    $this->otherProject = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->guest->id]);
});

function marketingUrl(Project $project, string $path = ''): string
{
    return "/dashboard/projects/{$project->uuid}/marketing{$path}";
}

test('unauthenticated users are redirected to login', function () {
    $this->get(marketingUrl($this->project))->assertRedirect('/login');
    $this->put(marketingUrl($this->project, '/profile'), ['industry' => 'x'])->assertRedirect('/login');
});

test('assigned members and admins can open the marketing tab', function () {
    $this->actingAs($this->member)
        ->get(marketingUrl($this->project))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/projects/marketing/index')
            ->where('profile.industry', null)
            ->where('canManage', true));

    $this->actingAs($this->admin)->get(marketingUrl($this->otherProject))->assertOk();
});

test('unassigned users cannot open the marketing tab', function () {
    $this->actingAs($this->member)->get(marketingUrl($this->otherProject))->assertForbidden();
    $this->actingAs($this->guest)->get(marketingUrl($this->otherProject))->assertForbidden();
});

test('guests open the marketing tab only to approve publications', function () {
    $this->actingAs($this->guest)
        ->get(marketingUrl($this->project))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canView', false)
            ->where('canApprove', true)
            ->where('profile', null)
            ->where('accounts', []));
});

test('a guest whose override drops marketing.approve cannot open the tab', function () {
    $this->project->users()->updateExistingPivot($this->guest->id, ['permissions' => [ProjectPermission::IssuesView->value]]);

    $this->actingAs($this->guest)->get(marketingUrl($this->project))->assertForbidden();
});

test('a member creates the brand profile on the first save and updates it after', function () {
    $this->actingAs($this->member)
        ->put(marketingUrl($this->project, '/profile'), [
            'industry' => 'Metalworking',
            'objective' => 'Generate sales inquiries',
            'primary_conversion' => 'WhatsApp inquiry',
        ])
        ->assertRedirect();

    $this->actingAs($this->member)
        ->put(marketingUrl($this->project, '/profile'), [
            'industry' => 'Metalworking',
            'tone' => 'Warm',
        ])
        ->assertRedirect();

    expect(BrandProfile::where('project_id', $this->project->id)->count())->toBe(1);

    $profile = $this->project->brandProfile()->first();
    expect($profile->industry)->toBe('Metalworking')
        ->and($profile->tone)->toBe('Warm')
        ->and($profile->objective)->toBeNull();
});

test('a viewer without marketing.manage cannot save the profile', function () {
    $this->project->users()->updateExistingPivot($this->member->id, [
        'permissions' => [ProjectPermission::MarketingView->value],
    ]);

    $this->actingAs($this->member)
        ->get(marketingUrl($this->project))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canManage', false));

    $this->actingAs($this->member)
        ->put(marketingUrl($this->project, '/profile'), ['industry' => 'Metalworking'])
        ->assertForbidden();

    expect(BrandProfile::count())->toBe(0);
});

test('guests and unassigned members cannot save the profile', function () {
    $this->actingAs($this->guest)
        ->put(marketingUrl($this->project, '/profile'), ['industry' => 'x'])
        ->assertForbidden();

    $this->actingAs($this->member)
        ->put(marketingUrl($this->otherProject, '/profile'), ['industry' => 'x'])
        ->assertForbidden();

    expect(BrandProfile::count())->toBe(0);
});

test('profile fields are validated', function () {
    $this->actingAs($this->member)
        ->put(marketingUrl($this->project, '/profile'), [
            'industry' => str_repeat('a', 256),
            'objective' => ['not', 'a', 'string'],
        ])
        ->assertSessionHasErrors(['industry', 'objective']);

    expect(BrandProfile::count())->toBe(0);
});

test('the profile is deleted with its project', function () {
    $this->project->brandProfile()->create(['industry' => 'Metalworking']);

    $this->project->delete();

    expect(BrandProfile::count())->toBe(0);
});
