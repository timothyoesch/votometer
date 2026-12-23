<?php

namespace App\Support\RichText;

/**
 * Renders Tiptap JSON to HTML on the server (D-055). The browser never sends
 * HTML that we store: only the JSON, checked against a whitelist here.
 * Everything not on the list is refused; all text is escaped; links are
 * limited to http(s) and mailto; mentions only resolve to known users.
 *
 * Text documents (D-098) also allow headings and tables, may be empty and
 * may be longer.
 */
class TiptapRenderer
{
    private const BLOCKS = [
        'doc' => null,
        'paragraph' => 'p',
        'bulletList' => 'ul',
        'orderedList' => 'ol',
        'listItem' => 'li',
        'blockquote' => 'blockquote',
    ];

    private const MARKS = [
        'bold' => 'strong',
        'italic' => 'em',
        'underline' => 'u',
        'strike' => 's',
        'code' => 'code',
        'link' => 'a',
    ];

    /** Only in text documents. Level 1 becomes <h2>: the page has the <h1>. */
    private const DOCUMENT_BLOCKS = [
        'table' => 'table',
        'tableRow' => 'tr',
        'tableHeader' => 'th',
        'tableCell' => 'td',
    ];

    private const MAX_DEPTH = 12;

    private const MAX_NODES = 5000;

    private const MAX_TEXT = 20000;

    private const DOCUMENT_MAX_NODES = 50000;

    private const DOCUMENT_MAX_TEXT = 300000;

    private int $nodes = 0;

    private int $textLength = 0;

    /**
     * @param  array<int|string, string>  $mentionable  user id => name; mentions of others are plain text
     */
    public function __construct(
        private readonly array $mentionable = [],
        private readonly bool $document = false,
    ) {}

    /**
     * For text documents (D-098): headings and tables, no mentions.
     */
    public static function forDocuments(): self
    {
        return new self([], document: true);
    }

    /**
     * Checks a document; throws InvalidRichTextException if anything is off.
     *
     * @return array{html: string, text: string, mentions: list<int>}
     */
    public function render(mixed $document): array
    {
        if (! is_array($document) || ($document['type'] ?? null) !== 'doc') {
            throw new InvalidRichTextException('The document must be a Tiptap "doc".');
        }

        $this->nodes = 0;
        $this->textLength = 0;
        $mentions = [];
        $html = $this->node($document, 0, $mentions);
        $text = trim((string) preg_replace('/\s+/u', ' ', $this->plain($document)));

        if ($text === '' && ! $this->document) {
            throw new InvalidRichTextException('The comment is empty.');
        }

        return ['html' => $html, 'text' => $text, 'mentions' => array_values(array_unique($mentions))];
    }

    /**
     * @param  array<mixed>  $node
     * @param  list<int>  $mentions
     */
    private function node(array $node, int $depth, array &$mentions): string
    {
        if (++$this->nodes > ($this->document ? self::DOCUMENT_MAX_NODES : self::MAX_NODES) || $depth > self::MAX_DEPTH) {
            throw new InvalidRichTextException('The comment is too large or too deeply nested.');
        }

        $type = $node['type'] ?? null;

        if ($type === 'text') {
            return $this->text($node);
        }

        if ($type === 'hardBreak') {
            return '<br>';
        }

        if ($type === 'mention') {
            $id = $node['attrs']['id'] ?? null;
            $label = (string) ($node['attrs']['label'] ?? '');

            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && isset($this->mentionable[(int) $id])) {
                $mentions[] = (int) $id;

                return '<span class="mention" data-user-id="'.(int) $id.'">@'.e($this->mentionable[(int) $id]).'</span>';
            }

            return e('@'.$label);
        }

        $blocks = $this->document ? [...self::BLOCKS, ...self::DOCUMENT_BLOCKS] : self::BLOCKS;

        if ($this->document && $type === 'heading') {
            $level = $node['attrs']['level'] ?? null;
            if (! in_array($level, [1, 2, 3], true)) {
                throw new InvalidRichTextException('Unsupported heading level.');
            }
            $blocks['heading'] = 'h'.($level + 1);
        }

        if (! is_string($type) || ! array_key_exists($type, $blocks)) {
            throw new InvalidRichTextException('Unsupported content: '.(is_string($type) ? $type : '?'));
        }

        $children = $node['content'] ?? [];
        if (! is_array($children)) {
            throw new InvalidRichTextException('Invalid content.');
        }

        $inner = '';
        foreach ($children as $child) {
            if (! is_array($child)) {
                throw new InvalidRichTextException('Invalid content.');
            }
            $inner .= $this->node($child, $depth + 1, $mentions);
        }

        $tag = $blocks[$type];

        if ($tag === 'td' || $tag === 'th') {
            return '<'.$tag.self::span($node).'>'.$inner.'</'.$tag.'>';
        }

        return $tag === null ? $inner : "<{$tag}>{$inner}</{$tag}>";
    }

    /**
     * Merged table cells: only whole numbers.
     *
     * @param  array<mixed>  $node
     */
    private static function span(array $node): string
    {
        $attrs = '';
        foreach (['colspan', 'rowspan'] as $name) {
            $value = $node['attrs'][$name] ?? 1;
            if (is_int($value) && $value > 1 && $value <= 50) {
                $attrs .= " {$name}=\"{$value}\"";
            }
        }

        return $attrs;
    }

    /**
     * @param  array<mixed>  $node
     */
    private function text(array $node): string
    {
        $text = $node['text'] ?? '';
        if (! is_string($text)) {
            throw new InvalidRichTextException('Invalid text.');
        }

        $this->textLength += mb_strlen($text);
        if ($this->textLength > ($this->document ? self::DOCUMENT_MAX_TEXT : self::MAX_TEXT)) {
            throw new InvalidRichTextException('The comment is too long.');
        }

        $html = e($text);

        foreach ((array) ($node['marks'] ?? []) as $mark) {
            $type = is_array($mark) ? ($mark['type'] ?? null) : null;

            if (! is_string($type) || ! isset(self::MARKS[$type])) {
                throw new InvalidRichTextException('Unsupported formatting: '.(is_string($type) ? $type : '?'));
            }

            if ($type === 'link') {
                $href = self::safeHref($mark['attrs']['href'] ?? null);
                // An unsafe link keeps its text, without the link.
                $html = $href === null ? $html : '<a href="'.e($href).'" target="_blank" rel="noopener noreferrer nofollow">'.$html.'</a>';

                continue;
            }

            $tag = self::MARKS[$type];
            $html = "<{$tag}>{$html}</{$tag}>";
        }

        return $html;
    }

    public static function safeHref(mixed $href): ?string
    {
        if (! is_string($href) || mb_strlen($href) > 2000) {
            return null;
        }

        $href = trim($href);
        $scheme = strtolower((string) parse_url($href, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https', 'mailto'], true) ? $href : null;
    }

    /**
     * Plain text for excerpts and search.
     *
     * @param  array<mixed>  $node
     */
    private function plain(array $node): string
    {
        return match ($node['type'] ?? null) {
            'text' => (string) ($node['text'] ?? ''),
            'mention' => '@'.(string) ($node['attrs']['label'] ?? ''),
            'hardBreak' => "\n",
            default => implode(' ', array_map(fn ($child) => is_array($child) ? $this->plain($child) : '', (array) ($node['content'] ?? []))),
        };
    }
}
