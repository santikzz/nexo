<?php

namespace App\Support;

use App\Enums\DocumentType;
use App\Models\Document;
use App\Models\User;

/**
 * Shapes a Document for the frontend. Shared by the project, single-document and
 * global listings so every page receives the same payload. When a search term is
 * given, a highlighted-preview snippet is computed from the indexed plain text.
 */
class DocumentPresenter
{
    public static function make(Document $document, User $user, bool $withContent = false, ?string $searchTerm = null): array
    {
        $canManage = $user->can('manage', $document);

        return [
            'id' => $document->id,
            'uuid' => $document->uuid,
            'title' => $document->title,
            'type' => $document->type->value,
            'is_personal' => $document->isPersonal(),
            'is_public' => $document->is_public,
            'content' => $withContent && $document->type === DocumentType::Rich ? ($document->content ?? []) : null,
            'snippet' => $searchTerm ? self::snippet($document->search_text, $searchTerm) : null,
            'preview_url' => $document->type === DocumentType::File ? $document->previewUrl() : null,
            'download_url' => $document->type === DocumentType::File ? $document->downloadUrl() : null,
            'file_name' => $document->file_name,
            'mime_type' => $document->mime_type,
            'size' => $document->size,
            'folder' => $document->folder ? [
                'uuid' => $document->folder->uuid,
                'name' => $document->folder->name,
            ] : null,
            'project' => $document->project ? [
                'uuid' => $document->project->uuid,
                'name' => $document->project->name,
                'color' => $document->project->color,
            ] : null,
            'access' => $document->generalAccess(),
            'invitees' => $canManage
                ? $document->invitees->map(fn (User $invitee) => [
                    'id' => $invitee->id,
                    'name' => $invitee->name,
                    'avatar' => $invitee->avatar,
                    'permission' => $invitee->pivot->permission,
                ])->values()
                : [],
            'creator' => $document->creator ? [
                'id' => $document->creator->id,
                'name' => $document->creator->name,
                'avatar' => $document->creator->avatar,
            ] : null,
            'can' => [
                'edit' => $document->canEdit($user),
                'delete' => $canManage,
                'manage' => $canManage,
                'change_access' => $user->can('changeAccess', $document),
                'move' => $user->can('move', $document),
                'duplicate' => $user->can('duplicate', $document),
            ],
            'created_at' => $document->created_at,
            'updated_at' => $document->updated_at,
            'deleted_at' => $document->deleted_at,
        ];
    }

    // ~160 character window centered on the first case-insensitive hit of the
    // term inside the indexed text. null when the term only matched the title.
    public static function snippet(?string $text, string $term, int $radius = 80): ?string
    {
        if (! $text) {
            return null;
        }

        $position = mb_stripos($text, $term);

        if ($position === false) {
            return null;
        }

        $start = max(0, $position - $radius);
        $snippet = mb_substr($text, $start, $radius * 2 + mb_strlen($term));
        $snippet = preg_replace('/\s+/', ' ', trim($snippet));

        return ($start > 0 ? '…' : '').$snippet.($start + mb_strlen($snippet) < mb_strlen($text) ? '…' : '');
    }
}
