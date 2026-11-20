<?php

namespace App\Models\Concerns;

use App\Services\ImageOptimizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Shared media handling for models that store uploaded files in their own columns.
 *
 * Files live on the model's media disk (mediaDiskName(), public by default) under
 * mediaDir(), so swapping local/s3/r2 needs no model changes. Columns store the raw
 * relative path. Public media exposes a URL via a mediaUrl() accessor; private media
 * is only ever served through short-lived signed URLs (see mediaTemporaryUrl()).
 *
 * Image attributes listed in mediaSizes() are resized and re-encoded to webp by
 * ImageOptimizer. Any other attribute (a document) is stored as uploaded.
 */
trait HasMediaAssets
{
    // directory this model's media is grouped under, e.g. "users/{id}".
    abstract public function mediaDir(): string;

    // image attribute => [mode, width, height], see ImageOptimizer::toWebp().
    public function mediaSizes(): array
    {
        return [];
    }

    // disk this model's media lives on. defaults to the public disk; models that
    // store sensitive files (e.g. Document) override this to the private disk.
    public function mediaDiskName(): string
    {
        return mediaDisk();
    }

    public function replaceMedia(string $attribute, UploadedFile $file): void
    {
        // store the new file first: a rejected upload must not delete the current one.
        $path = isset($this->mediaSizes()[$attribute])
            ? $this->storeMedia($this->optimizeMedia($attribute, $file->getPathname()))
            : $this->storeUpload($file);

        $this->deleteMedia($attribute);
        $this->{$attribute} = $path;
    }

    public function deleteMedia(string $attribute): void
    {
        $path = $this->getRawOriginal($attribute);

        if (! $path) {
            return;
        }

        Storage::disk($this->mediaDiskName())->delete($path);
        $this->{$attribute} = null;
    }

    public function deleteAllMedia(): void
    {
        Storage::disk($this->mediaDiskName())->deleteDirectory($this->mediaDir());
    }

    // webp bytes of the image at $source, sized for $attribute by mediaSizes().
    public function optimizeMedia(string $attribute, string $source): string
    {
        $binary = ImageOptimizer::toWebp($source, ...$this->mediaSizes()[$attribute]);

        if ($binary === null) {
            throw ValidationException::withMessages([
                $attribute => __('validation.image', ['attribute' => $attribute]),
            ]);
        }

        return $binary;
    }

    // the stored name and extension come from here, never from the client file name.
    // a path never changes content, so browsers and the cdn may cache it for good.
    public function storeMedia(string $binary): string
    {
        $path = $this->mediaDir().'/'.Str::random(40).'.webp';
        $options = ['CacheControl' => 'public, max-age=31536000, immutable'];

        if (! Storage::disk($this->mediaDiskName())->put($path, $binary, $options)) {
            throw new RuntimeException("Could not write media to [{$path}].");
        }

        return $path;
    }

    private function storeUpload(UploadedFile $file): string
    {
        $name = Str::random(40).'.'.$file->getClientOriginalExtension();

        return $file->storeAs($this->mediaDir(), $name, $this->mediaDiskName());
    }
}
