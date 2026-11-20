<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\BaseNotification;
use App\Support\Telegram;
use RuntimeException;

// sends BaseNotification::toTelegram() to the person's linked chat as plain text
class TelegramChannel
{
    public function send(User $notifiable, BaseNotification $notification): void
    {
        $text = $notification->toTelegram();

        // the queue loads the person again: they may have unlinked since
        if ($notifiable->telegram_chat_id === null || $text === null) {
            return;
        }

        $response = Telegram::call('sendMessage', [
            'chat_id' => $notifiable->telegram_chat_id,
            'text' => $text,
            'link_preview_options' => ['is_disabled' => true],
        ]);

        // the person blocked the bot or deleted the chat: stop sending to it
        if ($response->status() === 403) {
            $notifiable->forceFill(['telegram_chat_id' => null])->save();

            return;
        }

        if ($response->failed()) {
            // thrown so the queue retries. the bot api description never holds the token
            throw new RuntimeException('Telegram sendMessage failed: '.$response->status().' '.$response->json('description'));
        }
    }
}
