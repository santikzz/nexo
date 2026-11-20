<?php

namespace App\Support;

/**
 * Extracts plain text from BlockNote block JSON for search indexing. Walks the
 * block tree defensively: prod content may contain malformed nodes, so every
 * access is type-checked. Covers inline text, links, table cells (both the
 * legacy nested-array and the tableCell object shapes), media captions/names
 * and nested children.
 */
class BlockNoteText
{
    public static function extract(array $blocks): string
    {
        $parts = [];

        foreach ($blocks as $block) {
            if (is_array($block)) {
                self::collectBlock($block, $parts);
            }
        }

        return trim(implode("\n", array_filter($parts, fn (string $part) => $part !== '')));
    }

    private static function collectBlock(array $block, array &$parts): void
    {
        $content = $block['content'] ?? null;

        if (is_array($content)) {
            if (($content['type'] ?? null) === 'tableContent') {
                self::collectTable($content, $parts);
            } else {
                self::collectInline($content, $parts);
            }
        }

        $props = $block['props'] ?? null;

        if (is_array($props)) {
            foreach (['caption', 'name'] as $key) {
                if (is_string($props[$key] ?? null) && $props[$key] !== '') {
                    $parts[] = $props[$key];
                }
            }
        }

        foreach ($block['children'] ?? [] as $child) {
            if (is_array($child)) {
                self::collectBlock($child, $parts);
            }
        }
    }

    private static function collectInline(array $items, array &$parts): void
    {
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (is_string($item['text'] ?? null)) {
                $parts[] = $item['text'];
            }

            // links and styled wrappers nest their text one level down
            if (is_array($item['content'] ?? null)) {
                self::collectInline($item['content'], $parts);
            }
        }
    }

    private static function collectTable(array $table, array &$parts): void
    {
        foreach ($table['rows'] ?? [] as $row) {
            foreach (is_array($row) ? ($row['cells'] ?? []) : [] as $cell) {
                if (! is_array($cell)) {
                    continue;
                }

                // tableCell object shape nests inline content; legacy shape is
                // the inline content array itself.
                if (($cell['type'] ?? null) === 'tableCell' && is_array($cell['content'] ?? null)) {
                    self::collectInline($cell['content'], $parts);
                } else {
                    self::collectInline($cell, $parts);
                }
            }
        }
    }
}
