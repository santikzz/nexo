<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

// the organization's telegram bot (bot api over https). each person links their own
// private chat to it from Settings > Notifications, see TelegramWebhookController.
class Telegram
{
    public static function enabled(): bool
    {
        return filled(config('services.telegram.bot_token'))
            && filled(config('services.telegram.bot_username'))
            && filled(config('services.telegram.webhook_secret'));
    }

    public static function call(string $method, array $params = []): Response
    {
        $url = 'https://api.telegram.org/bot'.config('services.telegram.bot_token').'/'.$method;

        try {
            return Http::timeout(10)->post($url, $params);
        } catch (ConnectionException) {
            // the guzzle message holds the url, and the url holds the bot token
            throw new RuntimeException("Telegram {$method} failed: no connection.");
        }
    }

    // the deep link t.me/<bot>?start=<code>. the code is single use and lasts 10 minutes
    public static function linkUrl(User $user): string
    {
        $code = Str::random(40);
        Cache::put("telegram-link:{$code}", $user->id, now()->addMinutes(10));

        return 'https://t.me/'.config('services.telegram.bot_username').'?start='.$code;
    }

    public static function pullLinkUser(string $code): ?User
    {
        $id = Cache::pull("telegram-link:{$code}");

        return $id ? User::find($id) : null;
    }
}
