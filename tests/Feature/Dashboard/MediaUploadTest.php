<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);

    $this->user = User::factory()->create();
    $this->user->assignRole('admin');
});

test('guests cannot upload media', function () {
    $this->post('/dashboard/media/upload', [
        'file' => UploadedFile::fake()->image('photo.png'),
    ])->assertRedirect('/login');
});

test('an authenticated user uploads an image and gets back a url and path', function () {
    Storage::fake(mediaDisk());

    $response = $this->actingAs($this->user)->post('/dashboard/media/upload', [
        'file' => UploadedFile::fake()->image('photo.png'),
    ]);

    $response->assertOk()->assertJsonStructure(['url', 'path']);

    $path = $response->json('path');
    expect($path)->toStartWith('editor/');
    Storage::disk(mediaDisk())->assertExists($path);
});

test('upload rejects non-image files', function () {
    Storage::fake(mediaDisk());

    $this->actingAs($this->user)->post('/dashboard/media/upload', [
        'file' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
    ])->assertSessionHasErrors('file');
});
