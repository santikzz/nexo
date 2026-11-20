<?php

namespace App\Http\Controllers;

use App\Services\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Generic image upload for the rich text editor. Stores files on the configured
 * media disk under editor/{Y}/{m} and returns the resolved URL plus the raw path.
 * Images are shrunk and re-encoded to webp; a gif is kept as uploaded so a screen
 * recording in a bug report still plays. Authenticated dashboard users only
 * (enforced by the route middleware).
 */
class MediaUploadController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'file' => ['required', ...ImageOptimizer::rules()],
        ]);

        $file = $request->file('file');
        $dir = 'editor/'.now()->format('Y/m');

        if ($file->getMimeType() === 'image/gif') {
            $path = $file->storeAs($dir, Str::random(40).'.gif', mediaDisk());
        } else {
            $binary = ImageOptimizer::toWebp($file->getPathname(), 'fit', 2000, 2000);

            if ($binary === null) {
                throw ValidationException::withMessages(['file' => __('validation.image', ['attribute' => 'file'])]);
            }

            $path = $dir.'/'.Str::random(40).'.webp';

            if (! Storage::disk(mediaDisk())->put($path, $binary, ['CacheControl' => 'public, max-age=31536000, immutable'])) {
                throw new RuntimeException("Could not write media to [{$path}].");
            }
        }

        return response()->json([
            'url' => mediaUrl($path),
            'path' => $path,
        ]);
    }
}
