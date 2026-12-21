<?php

namespace App\Notifications;

use App\Models\SocialPublication;
use Illuminate\Support\Str;

// a publication needs approval, was approved / rejected, went out or failed
class SocialPublicationNotification extends BaseNotification
{
    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const PUBLISHED = 'published';

    public const FAILED = 'failed';

    public function __construct(private SocialPublication $publication, private string $event) {}

    public function component(): string
    {
        return 'social-publication';
    }

    protected function kind(): ?string
    {
        return 'marketing';
    }

    protected function payload(): array
    {
        $project = $this->publication->project;

        return [
            'event' => $this->event,
            'project' => $project->name,
            'caption' => Str::limit(trim((string) $this->publication->caption), 120) ?: null,
            'note' => $this->event === self::REJECTED ? $this->publication->review_note : null,
            'url' => route('projects.marketing.index', ['project' => $project, 'tab' => 'publish']),
        ];
    }

    public function toTelegram(): string
    {
        $data = $this->payload();
        $heading = match ($this->event) {
            self::SUBMITTED => 'Publicación para aprobar',
            self::APPROVED => 'Publicación aprobada',
            self::REJECTED => 'Publicación rechazada',
            self::PUBLISHED => 'Publicación publicada',
            default => 'No se pudo publicar',
        };

        return "{$heading}\n{$data['project']}\n{$data['url']}";
    }
}
