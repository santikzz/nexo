<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Support\Telegram;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

// base for every app notification. children declare the frontend component slug
// and their payload; the data shape is shared by the database and broadcast
// channels so the client renders the same way live or on reload.
abstract class BaseNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // the kinds of notification a person can mute in Settings → Notifications
    // (users.preferences.muted_notifications) or send to telegram
    // (users.preferences.telegram_notifications). system notices have no kind.
    public const KINDS = ['tasks', 'issues', 'issue_comments', 'calendar', 'marketing', 'forms'];

    // frontend component slug, mapped in resources/js/components/notifications/registry.ts
    abstract public function component(): string;

    // one of KINDS, or null for notices that are always sent
    protected function kind(): ?string
    {
        return null;
    }

    // notification-specific data merged into the payload
    abstract protected function payload(): array;

    // the plain text for telegram. it leaves the server, so it holds a heading, a title
    // and the link, never a body, a comment or personal data. null = no telegram
    public function toTelegram(): ?string
    {
        return null;
    }

    public function via(object $notifiable): array
    {
        $kind = $this->kind();
        $muted = $notifiable->preferences['muted_notifications'] ?? [];
        $channels = $kind !== null && in_array($kind, $muted, true) ? [] : ['database', 'broadcast'];

        // telegram is opt-in per kind (users.preferences.telegram_notifications), apart from the in-app mute
        $telegram = $notifiable->preferences['telegram_notifications'] ?? [];

        if ($kind !== null && $notifiable instanceof User && $notifiable->telegram_chat_id !== null
            && in_array($kind, $telegram, true) && Telegram::enabled()) {
            $channels[] = TelegramChannel::class;
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'component' => $this->component(),
            ...$this->payload(),
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    // event name the client listens for on the private channel
    public function broadcastType(): string
    {
        return 'notification';
    }
}
