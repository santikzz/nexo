<?php

namespace App\Notifications;

use App\Mail\NoticeEmail;
use App\Models\ClientForm;

// a client sent a form, or changed the answers of one already sent. also by email
// unless the person muted forms
class FormSubmittedNotification extends BaseNotification
{
    public function __construct(private ClientForm $form, private bool $isUpdate) {}

    public function component(): string
    {
        return 'form-submitted';
    }

    protected function kind(): ?string
    {
        return 'forms';
    }

    protected function payload(): array
    {
        return [
            'client' => $this->form->client_name,
            'form' => $this->form->name,
            'is_update' => $this->isUpdate,
            'url' => route('forms.show', $this->form),
        ];
    }

    public function via(object $notifiable): array
    {
        $channels = parent::via($notifiable);

        return in_array('database', $channels, true) ? [...$channels, 'mail'] : $channels;
    }

    public function toMail(object $notifiable): NoticeEmail
    {
        $data = $this->payload();
        $body = $this->isUpdate
            ? "{$data['client']} cambió sus respuestas del formulario \"{$data['form']}\"."
            : "{$data['client']} completó el formulario \"{$data['form']}\".";

        return (new NoticeEmail($this->heading(), $data['client'], 'Nexo', $body, $data['url'], 'Ver las respuestas'))
            ->to($notifiable->email);
    }

    // the client's name stays out: telegram text leaves the server
    public function toTelegram(): string
    {
        $data = $this->payload();

        return "{$this->heading()}\n{$data['form']}\n{$data['url']}";
    }

    private function heading(): string
    {
        return $this->isUpdate ? 'Formulario actualizado' : 'Formulario completado';
    }
}
