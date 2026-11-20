<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Server-side link unfurler for the editors. Browsers can't cross-origin fetch a
 * page's <head>, so the client sends a url here and gets back OpenGraph metadata
 * (title/description/image/site) or, for YouTube, an embeddable player url.
 * Results are cached for a day. Authenticated dashboard users only.
 */
class LinkPreviewController extends Controller
{
    public function show(Request $request)
    {
        $data = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
        ]);

        $url = $data['url'];

        $key = 'link-preview:'.sha1($url);
        if ($cached = Cache::get($key)) {
            return response()->json($cached);
        }

        // youtube resolves through its own trusted oembed endpoint (never the caller's
        // host), so it skips the fetch guard. everything else is fetched directly, so
        // never let the server reach loopback/private/reserved hosts (ssrf).
        $preview = $this->youtube($url);
        if (! $preview) {
            if (! $this->isFetchable($url)) {
                return response()->json(['message' => 'invalid url'], 422);
            }
            $preview = $this->openGraph($url);
        }

        if (! $preview) {
            return response()->json(['message' => 'no preview'], 404);
        }

        Cache::put($key, $preview, now()->addDay());

        return response()->json($preview);
    }

    // only http(s) urls whose resolved ip is a public address may be fetched.
    private function isFetchable(string $url): bool
    {
        $parts = parse_url($url);
        if (! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return false;
        }

        $host = $parts['host'] ?? '';
        if ($host === '') {
            return false;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP)
            ? [$host]
            : array_merge(
                array_column(@dns_get_record($host, DNS_A) ?: [], 'ip'),
                array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'),
            );

        if (empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    // youtube links resolve to a playable embed via the public oembed endpoint.
    private function youtube(string $url): ?array
    {
        if (! preg_match('~(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([\w-]{11})~i', $url, $m)) {
            return null;
        }

        $id = $m[1];

        try {
            $res = Http::connectTimeout(4)->timeout(6)->get('https://www.youtube.com/oembed', [
                'url' => 'https://www.youtube.com/watch?v='.$id,
                'format' => 'json',
            ]);
        } catch (\Throwable) {
            $res = null;
        }

        $meta = $res && $res->ok() ? $res->json() : [];

        return [
            'type' => 'video',
            'url' => $url,
            'embedUrl' => 'https://www.youtube-nocookie.com/embed/'.$id,
            'title' => $meta['title'] ?? null,
            'description' => $meta['author_name'] ?? null,
            'image' => $meta['thumbnail_url'] ?? 'https://i.ytimg.com/vi/'.$id.'/hqdefault.jpg',
            'siteName' => 'YouTube',
        ];
    }

    private function openGraph(string $url): ?array
    {
        try {
            $res = Http::connectTimeout(4)
                ->timeout(6)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; NexoBot/1.0; +link-preview)'])
                ->get($url);
        } catch (\Throwable) {
            return null;
        }

        if (! $res->ok() || ! Str::contains(strtolower($res->header('Content-Type') ?? ''), 'text/html')) {
            return null;
        }

        $html = Str::limit($res->body(), 500000, '');
        $meta = $this->extractMeta($html);

        $title = $meta['og:title'] ?? $meta['twitter:title'] ?? $this->titleTag($html);
        if (! $title) {
            return null;
        }

        $image = $meta['og:image'] ?? $meta['twitter:image'] ?? $meta['twitter:image:src'] ?? null;

        return [
            'type' => 'link',
            'url' => $url,
            'title' => $title,
            'description' => $meta['og:description'] ?? $meta['twitter:description'] ?? $meta['description'] ?? null,
            'image' => $image ? $this->absoluteUrl($image, $url) : null,
            'siteName' => $meta['og:site_name'] ?? parse_url($url, PHP_URL_HOST),
        ];
    }

    // pull <meta property|name="..." content="..."> pairs regardless of attribute order.
    private function extractMeta(string $html): array
    {
        $out = [];
        if (! preg_match_all('/<meta\b[^>]*>/i', $html, $tags)) {
            return $out;
        }

        foreach ($tags[0] as $tag) {
            $key = $this->attr($tag, 'property') ?? $this->attr($tag, 'name');
            $content = $this->attr($tag, 'content');
            if ($key !== null && $content !== null) {
                $out[strtolower($key)] = html_entity_decode($content, ENT_QUOTES | ENT_HTML5);
            }
        }

        return $out;
    }

    private function attr(string $tag, string $name): ?string
    {
        $name = preg_quote($name, '/');
        if (preg_match('/\b'.$name.'\s*=\s*"([^"]*)"/i', $tag, $m)) {
            return $m[1];
        }
        if (preg_match('/\b'.$name."\\s*=\\s*'([^']*)'/i", $tag, $m)) {
            return $m[1];
        }

        return null;
    }

    private function titleTag(string $html): ?string
    {
        if (preg_match('/<title\b[^>]*>(.*?)<\/title>/is', $html, $m)) {
            return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)) ?: null;
        }

        return null;
    }

    private function absoluteUrl(string $src, string $base): string
    {
        if (Str::startsWith($src, ['http://', 'https://'])) {
            return $src;
        }
        if (Str::startsWith($src, '//')) {
            return 'https:'.$src;
        }

        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');

        return Str::startsWith($src, '/') ? $origin.$src : $origin.'/'.ltrim($src, '/');
    }
}
