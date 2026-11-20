<?php

namespace App\Console\Commands;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class EmailTest extends Command
{
    protected $signature = 'email:test {email}';

    protected $description = 'Send a test email to verify the SMTP configuration';

    public function handle()
    {
        $email = $this->argument('email');

        $validator = Validator::make(['email' => $email], ['email' => ['required', 'email']]);

        if ($validator->fails()) {
            $this->error('Invalid email address: '.$email);

            return 1;
        }

        try {
            Mail::raw('This is a test email from '.config('app.name').' to verify the SMTP configuration.', function ($message) use ($email) {
                $message->to($email)->subject('SMTP Test - '.config('app.name'));
            });

            $this->info('Test email sent to '.$email);
        } catch (Exception $e) {
            $this->error('Failed to send email: '.$e->getMessage());

            return 1;
        }
    }
}
