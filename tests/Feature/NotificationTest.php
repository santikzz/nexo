<?php

use App\Models\User;
use App\Notifications\BaseNotification;
use Illuminate\Notifications\Messages\BroadcastMessage;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->other = User::factory()->create();
});

// a minimal concrete notification for testing the base contract
class FakeNotification extends BaseNotification
{
    public function component(): string
    {
        return 'fake-notification';
    }

    protected function payload(): array
    {
        return ['title' => 'hello'];
    }
}

function notify(User $user): void
{
    $user->notify(new FakeNotification);
}

test('guests are redirected to login', function () {
    $this->get('/dashboard/notifications')->assertRedirect('/login');
    $this->get('/dashboard/notifications/recent')->assertRedirect('/login');
});

test('notifying a user stores the component and payload in data', function () {
    notify($this->user);

    $row = $this->user->notifications()->first();
    expect($row->data['component'])->toBe('fake-notification')
        ->and($row->data['title'])->toBe('hello');
});

test('base notification broadcasts the same data shape', function () {
    $message = (new FakeNotification)->toBroadcast($this->user);

    expect($message)->toBeInstanceOf(BroadcastMessage::class)
        ->and($message->data['component'])->toBe('fake-notification');
});

test('recent returns the unread count and items scoped to the owner', function () {
    notify($this->user);
    notify($this->other);

    $this->actingAs($this->user)
        ->getJson('/dashboard/notifications/recent')
        ->assertOk()
        ->assertJsonPath('unread', 1)
        ->assertJsonCount(1, 'data');
});

test('a user can mark one notification as read', function () {
    notify($this->user);
    $id = $this->user->notifications()->first()->id;

    $this->actingAs($this->user)
        ->postJson("/dashboard/notifications/{$id}/read")
        ->assertOk();

    expect($this->user->unreadNotifications()->count())->toBe(0);
});

test('a user can mark all notifications as read', function () {
    notify($this->user);
    notify($this->user);

    $this->actingAs($this->user)
        ->postJson('/dashboard/notifications/read-all')
        ->assertOk();

    expect($this->user->fresh()->unreadNotifications()->count())->toBe(0);
});

test('a user cannot read another users notification', function () {
    notify($this->other);
    $id = $this->other->notifications()->first()->id;

    $this->actingAs($this->user)
        ->postJson("/dashboard/notifications/{$id}/read")
        ->assertNotFound();
});

test('a user can delete their own notification', function () {
    notify($this->user);
    $id = $this->user->notifications()->first()->id;

    $this->actingAs($this->user)
        ->deleteJson("/dashboard/notifications/{$id}")
        ->assertOk();

    expect($this->user->notifications()->count())->toBe(0);
});

test('a user cannot delete another users notification', function () {
    notify($this->other);
    $id = $this->other->notifications()->first()->id;

    $this->actingAs($this->user)
        ->deleteJson("/dashboard/notifications/{$id}")
        ->assertNotFound();
});
