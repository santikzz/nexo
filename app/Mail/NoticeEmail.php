<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

// a short notice about a project with an optional link (client notices, account warnings)
class NoticeEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public string $projectName,
        public string $senderName,
        public string $body,
        public ?string $url = null,
        public ?string $linkLabel = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->subjectLine}: {$this->projectName}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.notice');
    }
}
