<?php

namespace App\Mail;

use App\Models\UserInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

// the registration link an admin sends from the users list
class InvitationEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $url,
        public string $inviterName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You are invited to '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.invitation',
            with: [
                'url' => $this->url,
                'inviterName' => $this->inviterName,
                'days' => UserInvitation::DAYS,
            ],
        );
    }
}
