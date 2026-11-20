<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Folder;
use Illuminate\Support\Collection;

/**
 * Builds the nested folder + document tree shown beside the document editor and
 * viewer (the google-docs-style left panel). Folders nest their child folders
 * and documents; the active document is flagged so the panel can highlight it.
 */
class DocumentTreePresenter
{
    /**
     * @param  Collection<int, Folder>  $folders  folders in the document's scope
     * @param  Collection<int, Document>  $documents  accessible documents in the scope
     */
    public static function tree(Collection $folders, Collection $documents, string $activeUuid): array
    {
        $foldersByParent = $folders->groupBy('parent_id');
        $docsByFolder = $documents->groupBy('folder_id');

        $build = function (?int $folderId, int $depth) use (&$build, $foldersByParent, $docsByFolder, $activeUuid): array {
            if ($depth > Folder::MAX_DEPTH) {
                return [];
            }

            $nodes = [];

            foreach ($foldersByParent->get($folderId ?? '', collect()) as $folder) {
                $nodes[] = [
                    'type' => 'folder',
                    'uuid' => $folder->uuid,
                    'name' => $folder->name,
                    'children' => $build($folder->id, $depth + 1),
                ];
            }

            foreach ($docsByFolder->get($folderId ?? '', collect()) as $document) {
                $nodes[] = [
                    'type' => 'doc',
                    'uuid' => $document->uuid,
                    'name' => $document->title,
                    'doc_type' => $document->type->value,
                    'is_active' => $document->uuid === $activeUuid,
                ];
            }

            return $nodes;
        };

        return $build(null, 0);
    }
}
