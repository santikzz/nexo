<?php

use App\Enums\Permission;
use App\Mail\InvitationEmail;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    Mail::fake();

    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');
});

// the plain token from the link the admin got back
function inviteToken(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query['invite'];
}

function signUp(string $token, array $overrides = [])
{
    return test()->post('/register', [
        'name' => 'Invited Person',
        'email' => 'invited@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'invite' => $token,
        ...$overrides,
    ]);
}

// ---------------------------------------------------------------------------
// creating a link
// ---------------------------------------------------------------------------

test('guests cannot create an invite link', function () {
    $this->postJson('/dashboard/users/invitations', ['role' => 'member'])->assertUnauthorized();
});

test('a user without admin.users cannot create an invite link', function () {
    $this->actingAs($this->member)
        ->postJson('/dashboard/users/invitations', ['role' => 'member'])
        ->assertForbidden();

    expect(UserInvitation::count())->toBe(0);
});

test('an admin creates a link and only its hash is stored', function () {
    $url = $this->actingAs($this->admin)
        ->postJson('/dashboard/users/invitations', ['role' => 'guest'])
        ->assertOk()
        ->assertJson(['emailed' => false])
        ->json('url');

    $token = inviteToken($url);
    $invitation = UserInvitation::sole();

    expect($invitation->token)->toBe(hash('sha256', $token));
    expect($invitation->role->name)->toBe('guest');
    expect($invitation->expires_at->isFuture())->toBeTrue();
    expect(AuditLog::where('action', 'user.invited')->exists())->toBeTrue();
    Mail::assertNothingQueued();
});

test('the link goes out by email when the admin gives one', function () {
    $this->actingAs($this->admin)
        ->postJson('/dashboard/users/invitations', ['role' => 'member', 'email' => 'new@example.com'])
        ->assertOk()
        ->assertJson(['emailed' => true]);

    Mail::assertQueued(InvitationEmail::class, fn (InvitationEmail $mail) => $mail->hasTo('new@example.com'));
});

test('the admin role is never offered through a link', function () {
    $this->actingAs($this->admin)
        ->postJson('/dashboard/users/invitations', ['role' => 'admin'])
        ->assertJsonValidationErrors('role');
});

test('a delegated admin cannot invite with a role they do not fully hold', function () {
    Role::create(['name' => 'helpdesk', 'feature_permissions' => [Permission::AdminUsers->value]]);
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('helpdesk');

    $this->actingAs($helpdesk)
        ->postJson('/dashboard/users/invitations', ['role' => 'member'])
        ->assertJsonValidationErrors('role');
});

test('the link request validates the role and the email', function () {
    $this->actingAs($this->admin)
        ->postJson('/dashboard/users/invitations', ['role' => 'nope', 'email' => 'not-an-email'])
        ->assertJsonValidationErrors(['role', 'email']);

    $this->actingAs($this->admin)
        ->postJson('/dashboard/users/invitations', ['role' => 'member', 'email' => $this->member->email])
        ->assertJsonValidationErrors('email');

    $this->actingAs($this->admin)
        ->postJson('/dashboard/users/invitations', ['role' => 'member', 'email' => str_repeat('a', 250).'@example.com'])
        ->assertJsonValidationErrors('email');
});

// ---------------------------------------------------------------------------
// using a link
// ---------------------------------------------------------------------------

test('the register page shows the role of a valid link', function () {
    [, $token] = UserInvitation::issue($this->admin, Role::findByName('guest'));

    $this->get("/register?invite={$token}")
        ->assertInertia(fn ($page) => $page
            ->component('auth/register')
            ->where('invitation.token', $token)
            ->where('invitation.role', 'guest'));
});

test('the register page sends an unknown link to the login', function () {
    $this->get('/register?invite=unknown')
        ->assertRedirect('/login')
        ->assertSessionHas('error', 'auth:invitation_invalid');
});

test('a sign-up through a link is approved, gets the role and is signed in', function () {
    [$invitation, $token] = UserInvitation::issue($this->admin, Role::findByName('member'));

    signUp($token)->assertRedirect(route('dashboard'));

    $user = User::where('email', 'invited@example.com')->sole();
    expect($user->isAccepted())->toBeTrue();
    expect($user->getRoleNames()->all())->toBe(['member']);
    expect($invitation->fresh()->used_at)->not->toBeNull();
    expect(AuditLog::where('action', 'user.joined')->exists())->toBeTrue();
    $this->assertAuthenticatedAs($user);
});

test('a link works only once', function () {
    [, $token] = UserInvitation::issue($this->admin, Role::findByName('member'));

    signUp($token)->assertRedirect(route('dashboard'));
    auth()->logout();

    signUp($token, ['name' => 'Second Person', 'email' => 'second@example.com'])
        ->assertRedirect('/login')
        ->assertSessionHas('error', 'auth:invitation_invalid');

    expect(User::where('email', 'second@example.com')->exists())->toBeFalse();
});

test('an expired link is refused', function () {
    [$invitation, $token] = UserInvitation::issue($this->admin, Role::findByName('member'));
    $invitation->forceFill(['expires_at' => now()->subMinute()])->save();

    signUp($token)->assertSessionHas('error', 'auth:invitation_invalid');

    expect(User::where('email', 'invited@example.com')->exists())->toBeFalse();
});

test('a link closes when its inviter can no longer manage users', function () {
    [, $token] = UserInvitation::issue($this->admin, Role::findByName('member'));
    $this->admin->syncRoles(['member']);

    $this->get("/register?invite={$token}")->assertRedirect('/login');
    signUp($token)->assertSessionHas('error', 'auth:invitation_invalid');

    expect(User::where('email', 'invited@example.com')->exists())->toBeFalse();
});

test('a failed sign-up does not use up the link', function () {
    [$invitation, $token] = UserInvitation::issue($this->admin, Role::findByName('member'));

    // the email is taken, so no account is made
    signUp($token, ['email' => $this->member->email])->assertSessionHasErrors('email');

    expect($invitation->fresh()->used_at)->toBeNull();
});
