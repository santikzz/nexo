<?php

namespace App\Notifications;

// quick notification for verifying the pipeline (renders via the default component).
class TestNotification extends BaseNotification
{
    public function __construct(private string $message = 'It works!') {}

    public function component(): string
    {
        return 'default-notification';
    }

    protected function payload(): array
    {
        return [
            'title' => 'Test notification',
            'message' => $this->message,
        ];
    }
}
