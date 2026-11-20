<?php

use App\Models\Settings;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');
});

test('guests are redirected to login', function () {
    $this->get('/dashboard/admin/general')->assertRedirect('/login');
});

test('non-admins cannot access general settings', function () {
    $this->actingAs($this->member)->get('/dashboard/admin/general')->assertForbidden();
    $this->actingAs($this->member)->post('/dashboard/admin/general', [])->assertForbidden();
});

test('admins can view general settings', function () {
    $this->actingAs($this->admin)->get('/dashboard/admin/general')->assertOk();
});

test('the administration opens the first module the viewer may use', function () {
    $this->actingAs($this->admin)->get('/dashboard/admin')->assertRedirect('/dashboard/admin/users');
    $this->actingAs($this->member)->get('/dashboard/admin')->assertForbidden();
});

test('old settings urls redirect to the administration', function () {
    $this->actingAs($this->admin)->get('/dashboard/settings')->assertRedirect('/dashboard/admin');
    $this->actingAs($this->admin)->get('/dashboard/settings/tags')->assertRedirect('/dashboard/admin/tags');
    $this->actingAs($this->admin)->get('/dashboard/invoices')->assertRedirect('/dashboard/admin/invoices');
});

test('admins can update the auto-archive setting', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/admin/general', ['auto_archive_tasks_after' => 45])
        ->assertRedirect();

    expect((int) setting('auto_archive_tasks_after'))->toBe(45);
    expect(Settings::where('key', 'auto_archive_tasks_after')->value('type'))->toBe('integer');
});

test('update validates the auto-archive setting', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/admin/general', ['auto_archive_tasks_after' => 0])
        ->assertSessionHasErrors('auto_archive_tasks_after');

    $this->actingAs($this->admin)
        ->post('/dashboard/admin/general', ['auto_archive_tasks_after' => 'soon'])
        ->assertSessionHasErrors('auto_archive_tasks_after');
});
