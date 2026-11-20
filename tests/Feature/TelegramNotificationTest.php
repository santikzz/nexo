<?php

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\TaskNotification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);

    config(['services.telegram' => [
        'bot_token' => 'test-token',
        'bot_username' => 'zerrant_bot',
        'webhook_secret' => 'test-secret',
    ]]);

    $this->user = User::factory()->create(['name' => 'Bruno']);
    $this->user->assignRole('member');

    $this->project = Project::factory()->create(['name' => 'Apollo']);
    $this->task = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Fix the login']);
});

function telegramMessage(string $text, string $type = 'private', int $chatId = 555): array
{
    return ['update_id' => 1, 'message' => ['message_id' => 1, 'chat' => ['id' => $chatId, 'type' => $type], 'text' => $text]];
}

function telegramCode(User $user): string
{
    $location = test()->actingAs($user)->get('/settings/telegram/connect')->headers->get('Location');

    return str($location)->after('start=')->toString();
}

function sendToTelegram(array $update, string $secret = 'test-secret')
{
    return test()->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)->postJson('/telegram/webhook', $update);
}

// ---------------------------------------------------------------------------
// connect and disconnect
// ---------------------------------------------------------------------------

test('a guest cannot start a telegram link', function () {
    $this->get('/settings/telegram/connect')->assertRedirect('/login');
});

test('connect sends the browser to the bot with a one-time code', function () {
    $this->actingAs($this->user)
        ->get('/settings/telegram/connect')
        ->assertRedirectContains('https://t.me/zerrant_bot?start=');

    expect(telegramCode($this->user))->toMatch('/^[A-Za-z0-9]{40}$/');
});

test('connect is closed when the bot is not configured', function () {
    config(['services.telegram.bot_token' => null]);

    $this->actingAs($this->user)->get('/settings/telegram/connect')->assertNotFound();
});

test('disconnect unlinks the chat and records it', function () {
    $this->user->forceFill(['telegram_chat_id' => '555'])->save();

    $this->actingAs($this->user)->delete('/settings/telegram')->assertRedirect();

    expect($this->user->fresh()->telegram_chat_id)->toBeNull()
        ->and(AuditLog::where('action', 'user.telegram_unlinked')->value('subject_id'))->toBe($this->user->id);
});

test('the settings page shows only whether a chat is linked', function () {
    $this->user->forceFill(['telegram_chat_id' => '555'])->save();

    $this->actingAs($this->user)
        ->get('/settings/notifications')
        ->assertInertia(fn (Assert $page) => $page
            ->where('telegram.bot', 'zerrant_bot')
            ->where('telegram.connected', true)
            ->missing('auth.user.telegram_chat_id'));

    config(['services.telegram.bot_token' => null]);

    $this->actingAs($this->user)
        ->get('/settings/notifications')
        ->assertInertia(fn (Assert $page) => $page->where('telegram', null));
});

// ---------------------------------------------------------------------------
// webhook
// ---------------------------------------------------------------------------

test('the command registers the webhook with its secret', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);

    $this->artisan('telegram:webhook', ['--url' => 'https://dev.example.test/'])->assertSuccessful();

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/setWebhook')
        && $request['url'] === 'https://dev.example.test/telegram/webhook'
        && $request['secret_token'] === 'test-secret');
});

test('the command refuses a url that telegram cannot call', function () {
    Http::fake();

    $this->artisan('telegram:webhook', ['--url' => 'http://localhost:8000'])->assertFailed();

    Http::assertNothingSent();
});

test('the webhook refuses a request without the secret', function () {
    sendToTelegram(telegramMessage('/stop'), 'wrong')->assertForbidden();
    $this->postJson('/telegram/webhook', telegramMessage('/stop'))->assertForbidden();
});

test('the webhook is closed when the bot is not configured', function () {
    config(['services.telegram.bot_token' => null]);

    sendToTelegram(telegramMessage('/stop'))->assertNotFound();
});

test('start with a valid code links the chat once', function () {
    $code = telegramCode($this->user);

    sendToTelegram(telegramMessage("/start {$code}"))
        ->assertOk()
        ->assertJson(['method' => 'sendMessage', 'chat_id' => '555']);

    expect($this->user->fresh()->telegram_chat_id)->toBe('555')
        ->and(AuditLog::where('action', 'user.telegram_linked')->value('actor_id'))->toBe($this->user->id);

    // the code is spent: another chat cannot take the link
    sendToTelegram(telegramMessage("/start {$code}", chatId: 777))->assertOk();

    expect($this->user->fresh()->telegram_chat_id)->toBe('555');
});

test('a group chat cannot be linked', function () {
    $code = telegramCode($this->user);

    sendToTelegram(telegramMessage("/start {$code}", 'group', -100))->assertNoContent();

    expect($this->user->fresh()->telegram_chat_id)->toBeNull();
});

test('an unknown or forged code links nothing', function () {
    sendToTelegram(telegramMessage('/start '.str_repeat('a', 40)))->assertOk()->assertJson(['chat_id' => '555']);
    sendToTelegram(telegramMessage('hello'))->assertOk();
    sendToTelegram(['update_id' => 1, 'edited_message' => []])->assertNoContent();

    expect(User::whereNotNull('telegram_chat_id')->exists())->toBeFalse();
});

test('stop unlinks every account on that chat', function () {
    $this->user->forceFill(['telegram_chat_id' => '555'])->save();
    $other = User::factory()->create();
    $other->forceFill(['telegram_chat_id' => '777'])->save();

    sendToTelegram(telegramMessage('/stop'))->assertOk();

    expect($this->user->fresh()->telegram_chat_id)->toBeNull()
        ->and($other->fresh()->telegram_chat_id)->toBe('777');
});

// ---------------------------------------------------------------------------
// choosing kinds and sending
// ---------------------------------------------------------------------------

test('only known kinds can go to telegram', function () {
    $this->actingAs($this->user)
        ->patch('/dashboard/preferences', ['key' => 'telegram_notifications', 'value' => ['tasks', 'issues']])
        ->assertRedirect();

    expect($this->user->fresh()->preferences['telegram_notifications'])->toBe(['tasks', 'issues']);

    $this->actingAs($this->user)
        ->patch('/dashboard/preferences', ['key' => 'telegram_notifications', 'value' => ['security_alerts']])
        ->assertSessionHasErrors('value.0');
});

test('telegram gets only the chosen kinds of a linked person', function () {
    Notification::fake();

    $chosen = User::factory()->create(['preferences' => ['telegram_notifications' => ['tasks']]]);
    $chosen->forceFill(['telegram_chat_id' => '555'])->save();
    $other = User::factory()->create(['preferences' => ['telegram_notifications' => ['issues']]]);
    $other->forceFill(['telegram_chat_id' => '777'])->save();
    $unlinked = User::factory()->create(['preferences' => ['telegram_notifications' => ['tasks']]]);

    Notification::send([$chosen, $other, $unlinked], new TaskNotification($this->task, 'assigned'));

    $hasTelegram = fn ($notification, array $channels) => in_array(TelegramChannel::class, $channels, true);
    Notification::assertSentTo($chosen, TaskNotification::class, $hasTelegram);
    Notification::assertNotSentTo($other, TaskNotification::class, $hasTelegram);
    Notification::assertNotSentTo($unlinked, TaskNotification::class, $hasTelegram);
});

test('a kind muted in the app still goes to telegram', function () {
    $this->user->forceFill(['telegram_chat_id' => '555', 'preferences' => [
        'muted_notifications' => ['tasks'],
        'telegram_notifications' => ['tasks'],
    ]])->save();

    expect((new TaskNotification($this->task, 'assigned'))->via($this->user))->toBe([TelegramChannel::class]);

    config(['services.telegram.bot_token' => null]);

    expect((new TaskNotification($this->task, 'assigned'))->via($this->user))->toBe([]);
});

test('the bot sends the title and the link as plain text', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    $this->user->forceFill(['telegram_chat_id' => '555', 'preferences' => ['telegram_notifications' => ['tasks']]])->save();

    $this->user->notify(new TaskNotification($this->task, 'assigned'));

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telegram.org/bottest-token/sendMessage'
        && $request['chat_id'] === '555'
        && str_starts_with($request['text'], "Tarea asignada: Fix the login\nApollo\nhttp")
        && ! isset($request['parse_mode'])
        && $request['link_preview_options'] === ['is_disabled' => true]);
});

test('a blocked bot unlinks the chat', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403)]);
    $this->user->forceFill(['telegram_chat_id' => '555', 'preferences' => ['telegram_notifications' => ['tasks']]])->save();

    $this->user->notify(new TaskNotification($this->task, 'assigned'));

    expect($this->user->fresh()->telegram_chat_id)->toBeNull();
});

test('a failed send never puts the bot token in the error', function () {
    $this->user->forceFill(['telegram_chat_id' => '555', 'preferences' => ['telegram_notifications' => ['tasks']]])->save();

    Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://api.telegram.org/bottest-token/sendMessage'));

    expect(fn () => $this->user->notify(new TaskNotification($this->task, 'assigned')))
        ->toThrow(fn (RuntimeException $e) => expect($e->getMessage())->not->toContain('test-token'));
});

test('a failed send throws so the queue retries it', function () {
    $this->user->forceFill(['telegram_chat_id' => '555', 'preferences' => ['telegram_notifications' => ['tasks']]])->save();

    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Too Many Requests'], 429)]);

    expect(fn () => $this->user->notify(new TaskNotification($this->task, 'assigned')))
        ->toThrow(RuntimeException::class, 'Telegram sendMessage failed: 429 Too Many Requests');
});
