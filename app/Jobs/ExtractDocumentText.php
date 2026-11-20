<?php

namespace App\Jobs;

use App\Enums\DocumentType;
use App\Models\Document;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Extracts plain text from an uploaded file document into search_text so file
 * contents are searchable. Supports pdf (smalot/pdfparser), docx (zipped XML)
 * and plain text formats. Extraction failures fall back to the file name,
 * which the model already set as a placeholder on upload.
 */
class ExtractDocumentText implements ShouldQueue
{
    use Queueable;

    // cap stored text so a pathological file cannot bloat the row or the index.
    private const MAX_BYTES = 500_000;

    public function __construct(public Document $document) {}

    public function handle(): void
    {
        $document = $this->document;

        if ($document->type !== DocumentType::File || $document->trashed()) {
            return;
        }

        $path = $document->getRawOriginal('file_path');

        if (! $path || ! Storage::disk(mediaPrivateDisk())->exists($path)) {
            return;
        }

        $text = $this->extract($path, (string) $document->mime_type, (string) $document->file_name);

        if ($text === null || trim($text) === '') {
            return;
        }

        $document->search_text = $document->file_name."\n".mb_strcut(trim($text), 0, self::MAX_BYTES);
        $document->timestamps = false;
        $document->saveQuietly();
        $document->searchable();
    }

    private function extract(string $path, string $mimeType, string $fileName): ?string
    {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        try {
            if ($mimeType === 'application/pdf' || $extension === 'pdf') {
                return $this->extractPdf($path);
            }

            if ($extension === 'docx') {
                return $this->extractDocx($path);
            }

            if (str_starts_with($mimeType, 'text/') || in_array($extension, ['txt', 'md', 'csv', 'json', 'xml', 'log'])) {
                return Storage::disk(mediaPrivateDisk())->get($path);
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    private function extractPdf(string $path): ?string
    {
        $contents = Storage::disk(mediaPrivateDisk())->get($path);

        return $contents ? (new Parser)->parseContent($contents)->getText() : null;
    }

    // a docx is a zip archive; the document body lives in word/document.xml.
    private function extractDocx(string $path): ?string
    {
        $local = tempnam(sys_get_temp_dir(), 'docx');

        try {
            file_put_contents($local, Storage::disk(mediaPrivateDisk())->get($path));

            $zip = new ZipArchive;

            if ($zip->open($local) !== true) {
                return null;
            }

            $xml = $zip->getFromName('word/document.xml');
            $zip->close();

            if ($xml === false) {
                return null;
            }

            // closing paragraph tags become newlines so words don't run together
            $xml = str_replace('</w:p>', "\n", $xml);

            return strip_tags($xml);
        } finally {
            @unlink($local);
        }
    }
}
