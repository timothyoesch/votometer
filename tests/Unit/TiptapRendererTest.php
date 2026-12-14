<?php

use App\Support\RichText\InvalidRichTextException;
use App\Support\RichText\TiptapRenderer;

function doc(array ...$content): array
{
    return ['type' => 'doc', 'content' => $content];
}

function para(array ...$content): array
{
    return ['type' => 'paragraph', 'content' => $content];
}

function txt(string $text, array $marks = []): array
{
    return array_filter(['type' => 'text', 'text' => $text, 'marks' => $marks]);
}

it('renders the allowed formatting', function () {
    $result = (new TiptapRenderer)->render(doc(
        para(txt('Fett', [['type' => 'bold']]), txt(' und '), txt('kursiv', [['type' => 'italic']])),
        ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [para(txt('Punkt'))]]]],
    ));

    expect($result['html'])->toBe('<p><strong>Fett</strong> und <em>kursiv</em></p><ul><li><p>Punkt</p></li></ul>')
        ->and($result['text'])->toBe('Fett und kursiv Punkt');
});

it('escapes text, so no HTML gets through', function () {
    $html = (new TiptapRenderer)->render(doc(para(txt('<script>alert(1)</script><img src=x onerror=alert(1)>'))))['html'];

    expect($html)->toBe('<p>&lt;script&gt;alert(1)&lt;/script&gt;&lt;img src=x onerror=alert(1)&gt;</p>');
});

it('allows only http(s) and mailto links', function (string $href, bool $linked) {
    $html = (new TiptapRenderer)->render(doc(para(txt('Link', [['type' => 'link', 'attrs' => ['href' => $href]]]))))['html'];

    $linked
        ? expect($html)->toContain('<a href="'.e($href).'" target="_blank" rel="noopener noreferrer nofollow">Link</a>')
        : expect($html)->toBe('<p>Link</p>');
})->with([
    'https' => ['https://www.parlament.ch/de', true],
    'mailto' => ['mailto:buero@example.ch', true],
    'javascript' => ['javascript:alert(1)', false],
    'data' => ['data:text/html,<script>alert(1)</script>', false],
    'relative' => ['/admin', false],
    'mixed case' => ['JaVaScRiPt:alert(1)', false],
]);

it('escapes attribute breakouts in links', function () {
    $html = (new TiptapRenderer)->render(doc(para(txt('x', [['type' => 'link', 'attrs' => ['href' => 'https://a.ch/" onmouseover="alert(1)']]]))))['html'];

    expect($html)->not->toContain('" onmouseover')->toContain('&quot; onmouseover=&quot;');
});

it('resolves mentions of known users only', function () {
    $renderer = new TiptapRenderer([7 => 'Anna <Rosenwasser>']);

    $result = $renderer->render(doc(para(
        ['type' => 'mention', 'attrs' => ['id' => 7, 'label' => 'egal']],
        txt(' und '),
        ['type' => 'mention', 'attrs' => ['id' => 99, 'label' => 'Fremd']],
    )));

    expect($result['html'])->toBe('<p><span class="mention" data-user-id="7">@Anna &lt;Rosenwasser&gt;</span> und @Fremd</p>')
        ->and($result['mentions'])->toBe([7]);
});

it('refuses unknown content', function (array $document) {
    (new TiptapRenderer)->render($document);
})->throws(InvalidRichTextException::class)->with([
    'not a doc' => [['type' => 'paragraph']],
    'unknown node' => [doc(['type' => 'iframe', 'attrs' => ['src' => 'https://evil.example']])],
    'unknown mark' => [doc(para(txt('x', [['type' => 'textStyle', 'attrs' => ['style' => 'x']]])))],
    'image' => [doc(['type' => 'image', 'attrs' => ['src' => 'https://evil.example/x.png']])],
    'empty' => [doc(para())],
]);

it('refuses deeply nested documents', function () {
    $nested = array_reduce(range(1, 20), fn ($inner) => ['type' => 'blockquote', 'content' => [$inner]], para(txt('x')));

    expect(fn () => (new TiptapRenderer)->render(doc($nested)))->toThrow(InvalidRichTextException::class, 'too deeply nested');
    expect((new TiptapRenderer)->render(doc(['type' => 'blockquote', 'content' => [para(txt('x'))]]))['html'])->toBe('<blockquote><p>x</p></blockquote>');
});

it('refuses overlong text', function () {
    (new TiptapRenderer)->render(doc(para(txt(str_repeat('a', 20001)))));
})->throws(InvalidRichTextException::class);
