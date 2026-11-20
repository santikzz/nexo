<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\TestNotification;
use Illuminate\Console\Command;

class SendTestNotification extends Command
{
    protected $signature = 'notify:test {email? : the user to notify (defaults to the first user)} {message=It works!}';

    protected $description = 'Send a test notification to a user to verify the realtime pipeline';

    public function handle(): int
    {
        $email = $this->argument('email');

        $user = $email
            ? User::where('email', $email)->first()
            : User::first();

        if (! $user) {
            $this->error('No user found.');

            return self::FAILURE;
        }

        $user->notify(new TestNotification($this->argument('message')));

        $this->info("Test notification sent to {$user->email}.");

        return self::SUCCESS;
    }
}
