<?php

namespace App\Console\Commands;

use App\Support\Telegram;
use Illuminate\Console\Command;

class TelegramWebhook extends Command
{
    protected $signature = 'telegram:webhook {--url= : The public https base url, for example a tunnel in local dev (default: APP_URL)}';

    protected $description = 'Point the Telegram bot at this app (run once for each public url)';

    public function handle(): int
    {
        if (! Telegram::enabled()) {
            $this->error('Set TELEGRAM_BOT_TOKEN, TELEGRAM_BOT_USERNAME and TELEGRAM_WEBHOOK_SECRET first.');

            return self::FAILURE;
        }

        $base = $this->option('url');
        $url = $base ? rtrim($base, '/').route('telegram.webhook', absolute: false) : route('telegram.webhook');

        if (! str_starts_with($url, 'https://')) {
            $this->error("Telegram needs a public https url, not {$url}. In local dev, pass a tunnel with --url.");

            return self::FAILURE;
        }

        $response = Telegram::call('setWebhook', [
            'url' => $url,
            'secret_token' => config('services.telegram.webhook_secret'),
            'allowed_updates' => ['message'],
        ]);

        if (! $response->json('ok')) {
            $this->error('Telegram refused the webhook: '.$response->json('description', $response->status()));

            return self::FAILURE;
        }

        $this->info("Webhook set: {$url}");

        return self::SUCCESS;
    }
}
