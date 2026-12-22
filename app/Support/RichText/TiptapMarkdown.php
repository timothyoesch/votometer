<?php

namespace App\Support\RichText;

/**
 * Tiptap JSON of a text document as Markdown, for the download (D-098).
 * Only what TiptapRenderer accepts. Tables become GitHub tables: merged
 * cells are written once, and the first row is the header.
 */
class TiptapMarkdown
{
    /**
     * @param  array<mixed>  $document
     */
    public static function convert(array $document): string
    {
        $blocks = array_map(fn ($node) => is_array($node) ? self::block($node, '') : '', (array) ($document['content'] ?? []));

        return trim(implode("\n\n", array_filter($blocks, fn (string $b) => $b !== '')))."\n";
    }

    /**
     * @param  array<mixed>  $node
     */
    private static function block(array $node, string $indent): string
    {
        $content = array_filter((array) ($node['content'] ?? []), 'is_array');

        return match ($node['type'] ?? null) {
            'paragraph' => self::inline($content),
            'heading' => str_repeat('#', min(3, max(1, (int) ($node['attrs']['level'] ?? 1))) + 1).' '.self::inline($content),
            'blockquote' => implode("\n", array_map(
                fn (string $line) => rtrim('> '.$line),
                explode("\n", implode("\n\n", array_map(fn ($child) => self::block($child, ''), $content))),
            )),
            'bulletList' => self::list($content, $indent, fn () => '- '),
            'orderedList' => self::list($content, $indent, fn (int $i) => ($i + 1).'. '),
            'table' => self::table($content),
            default => self::inline($content),
        };
    }

    /**
     * @param  array<array<mixed>>  $items
     * @param  callable(int): string  $marker
     */
    private static function list(array $items, string $indent, callable $marker): string
    {
        $lines = [];
        foreach (array_values($items) as $i => $item) {
            $prefix = $marker($i);
            $children = array_values(array_filter((array) ($item['content'] ?? []), 'is_array'));
            foreach ($children as $j => $child) {
                $nested = in_array($child['type'] ?? null, ['bulletList', 'orderedList'], true);
                $text = self::block($child, $indent.str_repeat(' ', strlen($prefix)));
                $lines[] = $nested ? $text : $indent.($j === 0 ? $prefix : str_repeat(' ', strlen($prefix))).$text;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<array<mixed>>  $rows
     */
    private static function table(array $rows): string
    {
        $cells = array_map(fn (array $row) => array_map(
            fn ($cell) => is_array($cell)
                // `|` is already escaped as text.
                ? str_replace("\n", ' ', implode(' ', array_map(fn ($p) => is_array($p) ? self::block($p, '') : '', (array) ($cell['content'] ?? []))))
                : '',
            array_values((array) ($row['content'] ?? [])),
        ), array_values($rows));

        if ($cells === []) {
            return '';
        }

        $width = max(array_map('count', $cells));
        $line = fn (array $row) => '| '.implode(' | ', array_pad($row, $width, '')).' |';
        $lines = [$line($cells[0]), '|'.str_repeat(' --- |', $width)];
        foreach (array_slice($cells, 1) as $row) {
            $lines[] = $line($row);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<array<mixed>>  $nodes
     */
    private static function inline(array $nodes): string
    {
        $out = '';
        foreach ($nodes as $node) {
            $out .= match ($node['type'] ?? null) {
                'text' => self::text($node),
                'hardBreak' => "  \n",
                'mention' => '@'.(string) ($node['attrs']['label'] ?? ''),
                default => '',
            };
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $node
     */
    private static function text(array $node): string
    {
        $text = (string) ($node['text'] ?? '');
        $marks = array_column(array_filter((array) ($node['marks'] ?? []), 'is_array'), null, 'type');

        if (isset($marks['code'])) {
            return '`'.str_replace('`', '', $text).'`';
        }

        // Characters Markdown would read as formatting.
        $md = (string) preg_replace('/([\\\\`*_\[\]#<>|])/', '\\\\$1', $text);

        if (isset($marks['bold'])) {
            $md = "**{$md}**";
        }
        if (isset($marks['italic'])) {
            $md = "*{$md}*";
        }
        if (isset($marks['strike'])) {
            $md = "~~{$md}~~";
        }
        if (isset($marks['link'])) {
            $href = TiptapRenderer::safeHref($marks['link']['attrs']['href'] ?? null);
            $md = $href === null ? $md : '['.$md.']('.str_replace([' ', ')'], ['%20', '%29'], $href).')';
        }

        return $md;
    }
}
