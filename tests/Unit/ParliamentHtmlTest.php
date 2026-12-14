<?php

use App\Parliament\ParliamentHtml;

it('keeps the allowed markup and drops classes', function () {
    $html = ParliamentHtml::clean('<h2 class="Titel_d"><strong>Titel</strong></h2><p class="Standard_d">Text <i>kursiv</i></p><ul><li>eins</li></ul>');

    expect($html)->toBe('<h2><strong>Titel</strong></h2><p>Text <i>kursiv</i></p><ul><li>eins</li></ul>');
});

it('removes scripts, styles, event handlers and unsafe links', function () {
    $html = (string) ParliamentHtml::clean(
        '<p onclick="x()">Hallo<script>alert(1)</script><style>p{}</style>'
        .'<a href="javascript:alert(1)">böse</a> <a href="https://www.parlament.ch/x">gut</a>'
        .'<img src="https://tracker.example/x.gif"><iframe src="https://x"></iframe></p>',
    );

    expect($html)->not->toContain('script')
        ->not->toContain('onclick')
        ->not->toContain('style')
        ->not->toContain('javascript:')
        ->not->toContain('<img')
        ->not->toContain('iframe')
        ->toContain('<a href="https://www.parlament.ch/x" rel="noopener noreferrer nofollow" target="_blank">gut</a>');
});

it('treats empty or whitespace-only HTML as no text', function (mixed $input) {
    expect(ParliamentHtml::clean($input))->toBeNull();
})->with([null, '', '   ', '<p>&nbsp;</p>', '<p> </p><p><br></p>', 42]);

it('drops empty paragraphs between real ones', function () {
    expect(ParliamentHtml::clean('<p>Eins</p><p>&nbsp;</p><p>Zwei</p>'))->toBe('<p>Eins</p><p>Zwei</p>');
});

it('maps the Business fields to columns', function () {
    $texts = ParliamentHtml::texts(['SubmittedText' => '<p>A</p>', 'ReasonText' => null, 'FederalCouncilResponseText' => '<p>C</p>']);

    expect($texts)->toBe([
        'submitted_text' => '<p>A</p>',
        'reason_text' => null,
        'federal_council_response_text' => '<p>C</p>',
        'federal_council_proposal_text' => null,
        'initial_situation' => null,
    ]);
});
