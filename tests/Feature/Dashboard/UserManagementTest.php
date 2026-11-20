<?php

use App\Mail\PasswordResetEmail;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');
});

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get('/dashboard/admin/users')->assertRedirect('/login');
});

test('non-admins cannot access user management', function () {
    $this->actingAs($this->member)->get('/dashboard/admin/users')->assertForbidden();
    $this->actingAs($this->member)->get('/dashboard/users/create')->assertForbidden();
    $this->actingAs($this->member)
        ->post('/dashboard/users', [])
        ->assertForbidden();
});

test('admins can list users', function () {
    $this->actingAs($this->admin)->get('/dashboard/admin/users')->assertOk();
});

// ---------------------------------------------------------------------------
// create
// ---------------------------------------------------------------------------

test('admins can create a user', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/users', [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'password123',
            'roles' => ['member'],
        ])
        ->assertRedirect('/dashboard/admin/users');

    $user = User::where('email', 'jane@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasRole('member'))->toBeTrue();
});

test('store validates required fields and unique email', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/users', [
            'name' => '',
            'email' => $this->member->email,
            'roles' => ['member'],
        ])
        ->assertSessionHasErrors(['name', 'email', 'password']);
});

test('store rejects an unknown role', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/users', [
            'name' => 'Bad Role',
            'email' => 'bad@example.com',
            'password' => 'password123',
            'roles' => ['superuser'],
        ])
        ->assertSessionHasErrors('roles.0');
});

// ---------------------------------------------------------------------------
// update
// ---------------------------------------------------------------------------

test('admins can update a user without changing the password', function () {
    $original = $this->member->password;

    $this->actingAs($this->admin)
        ->post("/dashboard/users/{$this->member->uuid}", [
            'name' => 'Renamed',
            'email' => $this->member->email,
            'password' => '',
            'roles' => ['admin'],
        ])
        ->assertRedirect('/dashboard/admin/users');

    $this->member->refresh();
    expect($this->member->name)->toBe('Renamed');
    expect($this->member->password)->toBe($original);
    expect($this->member->hasRole('admin'))->toBeTrue();
});

// ---------------------------------------------------------------------------
// delete
// ---------------------------------------------------------------------------

test('admins can delete other users', function () {
    $this->actingAs($this->admin)
        ->delete("/dashboard/users/{$this->member->uuid}")
        ->assertRedirect();

    expect(User::find($this->member->id))->toBeNull();
});

test('admins cannot delete themselves', function () {
    $this->actingAs($this->admin)
        ->delete("/dashboard/users/{$this->admin->uuid}")
        ->assertForbidden();

    expect(User::find($this->admin->id))->not->toBeNull();
});

// ---------------------------------------------------------------------------
// approval (pending registrations)
// ---------------------------------------------------------------------------

test('admins can accept a pending user', function () {
    $pending = User::factory()->pending()->create();

    $this->actingAs($this->admin)
        ->post("/dashboard/users/{$pending->uuid}/accept")
        ->assertRedirect();

    $pending->refresh();
    expect($pending->accepted_at)->not->toBeNull();
    expect($pending->isAccepted())->toBeTrue();
});

test('admins can reject a pending user, deleting the account', function () {
    $pending = User::factory()->pending()->create();

    $this->actingAs($this->admin)
        ->delete("/dashboard/users/{$pending->uuid}/reject")
        ->assertRedirect();

    expect(User::find($pending->id))->toBeNull();
});

test('non-admins cannot accept or reject users', function () {
    $pending = User::factory()->pending()->create();

    $this->actingAs($this->member)
        ->post("/dashboard/users/{$pending->uuid}/accept")
        ->assertForbidden();

    $this->actingAs($this->member)
        ->delete("/dashboard/users/{$pending->uuid}/reject")
        ->assertForbidden();

    expect(User::find($pending->id))->not->toBeNull();
});

// ---------------------------------------------------------------------------
// password reset link
// ---------------------------------------------------------------------------

test('admins can send a password reset link', function () {
    Mail::fake();

    $this->actingAs($this->admin)
        ->post("/dashboard/users/{$this->member->uuid}/password-reset")
        ->assertRedirect()
        ->assertSessionHas('success', 'user.password_reset_sent');

    Mail::assertQueued(PasswordResetEmail::class, fn (PasswordResetEmail $mail) => $mail->hasTo($this->member->email));
    expect(AuditLog::firstWhere('action', 'user.password_reset_sent')->subject_id)->toBe($this->member->id);
});

test('a second reset link within a minute is refused', function () {
    Mail::fake();

    $this->actingAs($this->admin)->post("/dashboard/users/{$this->member->uuid}/password-reset");
    $this->actingAs($this->admin)
        ->post("/dashboard/users/{$this->member->uuid}/password-reset")
        ->assertSessionHas('error', 'user.password_reset_throttled');

    Mail::assertQueuedCount(1);
});

test('google accounts get no password reset link', function () {
    Mail::fake();
    $google = User::factory()->create(['provider' => 'google', 'provider_id' => '123']);

    $this->actingAs($this->admin)
        ->post("/dashboard/users/{$google->uuid}/password-reset")
        ->assertSessionHas('error', 'user.password_reset_google');

    Mail::assertNothingQueued();
});

test('guests and non-admins cannot send a password reset link', function () {
    Mail::fake();

    $this->post("/dashboard/users/{$this->member->uuid}/password-reset")->assertRedirect('/login');
    $this->actingAs($this->member)
        ->post("/dashboard/users/{$this->admin->uuid}/password-reset")
        ->assertForbidden();

    Mail::assertNothingQueued();
});

// ---------------------------------------------------------------------------
// media
// ---------------------------------------------------------------------------

test('uploading an avatar stores a file and saves the path', function () {
    Storage::fake(mediaDisk());

    $this->actingAs($this->admin)
        ->post('/dashboard/users', [
            'name' => 'With Avatar',
            'email' => 'avatar@example.com',
            'password' => 'password123',
            'roles' => ['member'],
            'avatar' => UploadedFile::fake()->image('avatar.png'),
        ])
        ->assertRedirect('/dashboard/admin/users');

    $user = User::where('email', 'avatar@example.com')->first();
    $path = $user->getRawOriginal('avatar');

    expect($path)->not->toBeNull();
    Storage::disk(mediaDisk())->assertExists($path);
});
