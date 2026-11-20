<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('guests cannot fetch link previews', function () {
    $this->get('/dashboard/link-preview?url=https://example.com')
        ->assertRedirect('/login');
});

test('an invalid url is rejected', function () {
    $this->actingAs($this->user)
        ->getJson('/dashboard/link-preview?url=not-a-url')
        ->assertStatus(422);
});

test('loopback and private hosts are refused (ssrf guard)', function () {
    Http::fake();

    $this->actingAs($this->user)
        ->getJson('/dashboard/link-preview?url='.urlencode('http://127.0.0.1/admin'))
        ->assertStatus(422);

    Http::assertNothingSent();
});

test('a youtube link resolves to a playable embed', function () {
    Http::fake([
        '*oembed*' => Http::response([
            'title' => 'Never Gonna Give You Up',
            'author_name' => 'Rick Astley',
            'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
        ]),
    ]);

    $this->actingAs($this->user)
        ->getJson('/dashboard/link-preview?url='.urlencode('https://www.youtube.com/watch?v=dQw4w9WgXcQ'))
        ->assertOk()
        ->assertJson([
            'type' => 'video',
            'embedUrl' => 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
            'title' => 'Never Gonna Give You Up',
            'siteName' => 'YouTube',
        ]);
});

test('a regular link is unfurled from opengraph tags', function () {
    Http::fake([
        '*' => Http::response(
            '<html><head>'
            .'<meta property="og:title" content="Example Article">'
            .'<meta property="og:description" content="A short summary.">'
            .'<meta property="og:image" content="/cover.png">'
            .'<meta property="og:site_name" content="Example">'
            .'</head></html>',
            200,
            ['Content-Type' => 'text/html; charset=utf-8'],
        ),
    ]);

    // a public ip literal passes the ssrf guard without needing a dns lookup.
    $this->actingAs($this->user)
        ->getJson('/dashboard/link-preview?url='.urlencode('http://93.184.216.34/article'))
        ->assertOk()
        ->assertJson([
            'type' => 'link',
            'title' => 'Example Article',
            'description' => 'A short summary.',
            'siteName' => 'Example',
            'image' => 'http://93.184.216.34/cover.png',
        ]);
});

test('previews are cached so the source is only fetched once', function () {
    Http::fake([
        '*' => Http::response(
            '<html><head><title>Cached</title></head></html>',
            200,
            ['Content-Type' => 'text/html'],
        ),
    ]);

    $url = '/dashboard/link-preview?url='.urlencode('http://93.184.216.34/page');

    $this->actingAs($this->user)->getJson($url)->assertOk();
    $this->actingAs($this->user)->getJson($url)->assertOk();

    Http::assertSentCount(1);
});
