<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Server-side cleaning for HTML produced by the Tiptap RichTextEditor. Keeps
 * the tags the editor emits (text marks, lists, headings, tables, images,
 * link-preview placeholders) and drops everything else, so content written by
 * guests is safe to render with RichTextContent.
 */
class RichText
{
    public const MAX_LENGTH = 50000;

    private static ?HtmlSanitizer $sanitizer = null;

    public static function sanitize(?string $html): ?string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return null;
        }

        $clean = trim(self::sanitizer()->sanitize($html));

        return $clean === '' ? null : $clean;
    }

    // true when the html has no visible text and no image
    public static function isBlank(?string $html): bool
    {
        if ($html === null || trim($html) === '') {
            return true;
        }

        return trim(html_entity_decode(strip_tags($html))) === '' && ! str_contains($html, '<img');
    }

    // the visible text on one line, for search
    public static function text(?string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>'], ' ', (string) $html)))));
    }

    // plain text preview for notifications
    public static function excerpt(?string $html, int $limit = 140): ?string
    {
        $text = self::text($html);

        return $text === '' ? null : mb_strimwidth($text, 0, $limit, '...');
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->withMaxInputLength(self::MAX_LENGTH)
                ->allowElement('p')
                ->allowElement('br')
                ->allowElement('strong')
                ->allowElement('b')
                ->allowElement('em')
                ->allowElement('i')
                ->allowElement('u')
                ->allowElement('s')
                ->allowElement('code')
                ->allowElement('pre')
                ->allowElement('blockquote')
                ->allowElement('ul')
                ->allowElement('ol')
                ->allowElement('li')
                ->allowElement('h1')
                ->allowElement('h2')
                ->allowElement('h3')
                ->allowElement('hr')
                ->allowElement('table')
                ->allowElement('thead')
                ->allowElement('tbody')
                ->allowElement('tr')
                ->allowElement('th', ['colspan', 'rowspan', 'colwidth'])
                ->allowElement('td', ['colspan', 'rowspan', 'colwidth'])
                ->allowElement('a', ['href'])
                ->allowElement('img', ['src', 'alt', 'title'])
                ->allowElement('div', ['data-link-preview', 'data-url'])
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowMediaSchemes(['http', 'https'])
                ->allowRelativeMedias()
                ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
                ->forceAttribute('a', 'target', '_blank'),
        );
    }
}
