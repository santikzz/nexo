<?php

namespace App\Notifications;

use App\Mail\NoticeEmail;
use App\Models\SocialAccount;

// a linkedin profile's access runs out soon; scheduled posts to it fail after that.
// also sent by email: missing it means posts that silently do not go out
class LinkedInExpiringNotification extends BaseNotification
{
    public function __construct(private SocialAccount $account) {}

    public function component(): string
    {
        return 'linkedin-expiring';
    }

    protected function kind(): ?string
    {
        return 'marketing';
    }

    protected function payload(): array
    {
        $project = $this->account->project;

        return [
            'project' => $project?->name,
            'account' => $this->account->name,
            'expires_at' => $this->account->token_expires_at?->toIso8601String(),
            'url' => $project ? route('projects.marketing.index', ['project' => $project, 'tab' => 'accounts']) : route('dashboard'),
        ];
    }

    public function via(object $notifiable): array
    {
        return [...parent::via($notifiable), 'mail'];
    }

    public function toMail(object $notifiable): NoticeEmail
    {
        $data = $this->payload();
        $date = $this->account->token_expires_at?->format('d/m/Y') ?? '';

        $body = "El acceso de Nexo al LinkedIn de {$data['account']} vence el {$date}. "
            .'Después de esa fecha las publicaciones programadas para ese perfil no van a salir. '
            .'Entrá a Marketing → Cuentas y tocá "Conectar LinkedIn" con ese perfil para renovarlo.';

        return (new NoticeEmail('LinkedIn por vencer', (string) $data['project'], 'Nexo', $body, $data['url'], 'Reconectar LinkedIn'))
            ->to($notifiable->email);
    }

    public function toTelegram(): string
    {
        $data = $this->payload();

        return "LinkedIn por vencer: {$data['account']}\n{$data['project']}\n{$data['url']}";
    }
}
