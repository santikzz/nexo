<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    {{-- Inline script to detect system dark mode preference and apply it immediately --}}
    <script>
        (function () {
            const appearance = '{{ $appearance ?? "system" }}';
            if (appearance === 'system') {
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (prefersDark) {
                    document.documentElement.classList.add('dark');
                }
            }
        })();
    </script>

    {{-- Inline style to set the HTML background color based on our theme in app.css --}}
    <style>
        html {
            background-color: oklch(1 0 0);
        }
        html.dark {
            background-color: oklch(0.145 0 0);
        }
    </style>

    <link rel="icon" href="/fav.ico" sizes="any">
    <title data-inertia>{{ $title ?? config('app.name', 'Nexo') }}</title>

    @if(isset($description))
        <meta name="description" content="{{ $description }}">
    @endif
    @if(isset($keywords))
        <meta name="keywords" content="{{ $keywords }}">
    @endif
    @if(isset($author))
        <meta name="author" content="{{ $author }}">
    @endif
    @if(isset($robots))
        <meta name="robots" content="{{ $robots }}">
    @endif
    @if(isset($canonical_url))
        <link rel="canonical" href="{{ $canonical_url }}">
    @endif
    @if(isset($language))
        <meta name="language" content="{{ $language }}">
    @endif
    @if(isset($og_title))
        <meta property="og:title" content="{{ $og_title }}">
    @endif
    @if(isset($og_description))
        <meta property="og:description" content="{{ $og_description }}">
    @endif
    @if(isset($og_image))
        <meta property="og:image" content="{{ $og_image }}">
    @endif
    @if(isset($og_image_alt))
        <meta property="og:image:alt" content="{{ $og_image_alt }}">
    @endif
    @if(isset($og_image_width))
        <meta property="og:image:width" content="{{ $og_image_width }}">
    @endif
    @if(isset($og_image_height))
        <meta property="og:image:height" content="{{ $og_image_height }}">
    @endif
    @if(isset($og_url))
        <meta property="og:url" content="{{ $og_url }}">
    @endif
    @if(isset($og_type))
        <meta property="og:type" content="{{ $og_type }}">
    @endif
    @if(isset($og_site_name))
        <meta property="og:site_name" content="{{ $og_site_name }}">
    @endif
    @if(isset($og_locale))
        <meta property="og:locale" content="{{ $og_locale }}">
    @endif

    @viteReactRefresh
    @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
    @inertiaHead
</head>

<body class="font-sans antialiased">
    @inertia
</body>

</html>