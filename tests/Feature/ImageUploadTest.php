<?php

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\ImageOptimizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(mediaDisk());
    Role::create(['name' => 'admin']);

    $this->user = User::factory()->create();
    $this->user->assignRole('admin');
});

function pngBytes(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    ob_start();
    imagepng($image);

    return ob_get_clean();
}

// UploadedFile::fake() takes the mime type from the client name; a real
// UploadedFile sniffs the contents, like a production request does.
function sniffedUpload(string $name, string $contents): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, $contents);

    return new UploadedFile($path, $name, null, null, true);
}

function uploadAvatar(UploadedFile $file)
{
    return test()->actingAs(test()->user)->post('/settings/profile', [
        'name' => test()->user->name,
        'email' => test()->user->email,
        'avatar' => $file,
    ]);
}

// [width, height, type] of a stored media file
function storedImage(string $path): array
{
    return array_slice(getimagesizefromstring(Storage::disk(mediaDisk())->get($path)), 0, 3);
}

test('an avatar is cropped to 512x512 and stored as webp', function () {
    uploadAvatar(UploadedFile::fake()->image('me.jpg', 1200, 800))->assertSessionHasNoErrors();

    $path = $this->user->refresh()->getRawOriginal('avatar');

    expect($path)->toEndWith('.webp')
        ->and(storedImage($path))->toBe([512, 512, IMAGETYPE_WEBP]);
});

test('a banner is cropped to 1500x500 and stored as webp', function () {
    $this->actingAs($this->user)->post('/settings/profile', [
        'name' => $this->user->name,
        'email' => $this->user->email,
        'banner' => UploadedFile::fake()->image('banner.png', 3000, 2000),
    ])->assertSessionHasNoErrors();

    expect(storedImage($this->user->refresh()->getRawOriginal('banner')))->toBe([1500, 500, IMAGETYPE_WEBP]);
});

test('a project logo keeps its aspect inside 512x512', function () {
    $project = Project::factory()->create();

    $this->actingAs($this->user)->post("/dashboard/projects/{$project->uuid}", [
        'name' => $project->name,
        'status' => $project->status->value,
        'color' => $project->color,
        'currency' => $project->currency,
        'logo' => UploadedFile::fake()->image('logo.png', 1000, 250),
    ])->assertSessionHasNoErrors();

    expect(storedImage($project->refresh()->getRawOriginal('logo_path')))->toBe([512, 128, IMAGETYPE_WEBP]);
});

test('an editor image is shrunk to webp and a gif keeps its original bytes', function () {
    $path = $this->actingAs($this->user)
        ->post('/dashboard/media/upload', ['file' => UploadedFile::fake()->image('shot.png', 4000, 1000)])
        ->assertOk()
        ->json('path');

    expect($path)->toEndWith('.webp')
        ->and(storedImage($path))->toBe([2000, 500, IMAGETYPE_WEBP]);

    $gif = UploadedFile::fake()->image('recording.gif', 300, 200);
    $gifPath = $this->actingAs($this->user)->post('/dashboard/media/upload', ['file' => $gif])->assertOk()->json('path');

    expect($gifPath)->toEndWith('.gif')
        ->and(Storage::disk(mediaDisk())->get($gifPath))->toBe(file_get_contents($gif->getPathname()));
});

test('the google avatar goes through the optimizer', function () {
    Http::fake(['*' => Http::response(pngBytes(96, 96))]);

    $this->user->setAvatarFromUrl('https://lh3.googleusercontent.com/a/photo');
    $this->user->save();

    $path = $this->user->refresh()->getRawOriginal('avatar');
    expect($path)->toEndWith('.webp')
        ->and(storedImage($path))->toBe([96, 96, IMAGETYPE_WEBP]);
});

// laravel's mimes rule already refuses a .php client name; .html slips past it.
test('a polyglot with a valid image header is stored as a clean webp, never under the client extension', function () {
    uploadAvatar(sniffedUpload('me.html', pngBytes(64, 64).'<script>alert(document.cookie)</script>'))->assertSessionHasNoErrors();

    $path = $this->user->refresh()->getRawOriginal('avatar');

    expect($path)->toEndWith('.webp')
        ->and(Storage::disk(mediaDisk())->get($path))->not->toContain('<script>');
});

test('uploads that are not a small jpeg, png, webp or gif are rejected', function (UploadedFile $file) {
    uploadAvatar($file)->assertSessionHasErrors('avatar');

    expect($this->user->refresh()->getRawOriginal('avatar'))->toBeNull();
})->with([
    'php renamed to jpg' => fn () => sniffedUpload('me.jpg', '<?php echo 1; ?>'),
    'svg renamed to png' => fn () => sniffedUpload('me.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'over 5mb' => fn () => UploadedFile::fake()->image('me.jpg')->size(ImageOptimizer::MAX_KB + 1),
    'too many pixels' => fn () => sniffedUpload('me.png', pngBytes(ImageOptimizer::MAX_SIDE + 1, 10)),
]);

test('a rejected upload keeps the current image', function () {
    uploadAvatar(UploadedFile::fake()->image('me.jpg', 600, 600))->assertSessionHasNoErrors();
    $path = $this->user->refresh()->getRawOriginal('avatar');

    uploadAvatar(sniffedUpload('me.png', '<?php echo 1; ?>'))->assertSessionHasErrors('avatar');

    expect($this->user->refresh()->getRawOriginal('avatar'))->toBe($path);
    Storage::disk(mediaDisk())->assertExists($path);
});

test('fit keeps the aspect, cover crops to the box, and neither upscales', function (string $mode, array $source, array $box, array $expected) {
    $path = tempnam(sys_get_temp_dir(), 'img');
    file_put_contents($path, pngBytes(...$source));

    [$width, $height] = getimagesizefromstring(ImageOptimizer::toWebp($path, $mode, ...$box));
    unlink($path);

    expect([$width, $height])->toBe($expected);
})->with([
    'fit shrinks a wide image' => ['fit', [3000, 1000], [1600, 1600], [1600, 533]],
    'fit leaves a small image' => ['fit', [300, 200], [1600, 1600], [300, 200]],
    'cover crops to the box' => ['cover', [3000, 2000], [1500, 500], [1500, 500]],
    'cover crops a small image without upscaling' => ['cover', [1000, 1000], [1500, 500], [1000, 333]],
]);
