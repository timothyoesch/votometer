<?php

use App\Enums\WorkspaceRole;
use App\Guests\GuestSession;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\AffairDocumentVersion;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Workspace;
use App\Support\RichText\InvalidRichTextException;
use App\Support\RichText\TiptapMarkdown;
use App\Support\RichText\TiptapRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

// Text documents, versions and the Briefing (D-098).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor, ['name' => 'Eva Editor']);
    $this->other = memberOf($this->workspace, WorkspaceRole::Editor, ['name' => 'Otto Anders']);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
});

function textDoc(string ...$paragraphs): array
{
    return ['type' => 'doc', 'content' => array_map(fn (string $p) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $p]]], $paragraphs)];
}

function newText(string $title = 'Argumentarium'): AffairDocument
{
    test()->actingAs(test()->editor)->post(route('workspaces.affairs.documents.store', [test()->workspace, test()->affair]), ['kind' => 'text', 'title' => $title])
        ->assertRedirect();

    return AffairDocument::query()->where('title', $title)->sole();
}

function saveText(AffairDocument $document, array $data, $as = null)
{
    return test()->actingAs($as ?? test()->editor)->put(route('workspaces.affairs.documents.update', [test()->workspace, test()->affair, $document]), [
        'title' => $document->title, 'body' => textDoc('Text'), 'version' => $document->version, ...$data,
    ]);
}

function textPage(AffairDocument $document, array $query = []): array
{
    return test()->get(route('workspaces.affairs.documents.show', [test()->workspace, test()->affair, $document, ...$query]))
        ->assertOk()->viewData('page')['props'];
}

describe('writing', function () {
    it('creates an empty text and opens it for writing', function () {
        $this->actingAs($this->editor)->post(route('workspaces.affairs.documents.store', [$this->workspace, $this->affair]), ['kind' => 'text', 'title' => 'Argumentarium'])
            ->assertRedirect(route('workspaces.affairs.documents.show', [$this->workspace, $this->affair, AffairDocument::query()->sole(), 'edit' => 1]));

        $document = AffairDocument::query()->sole();
        expect($document->isText())->toBeTrue()
            ->and($document->version)->toBe(1)
            ->and($document->versions()->count())->toBe(1)
            ->and(Activity::query()->where('event', 'document.added')->exists())->toBeTrue();

        expect(textPage($document))->toMatchArray(['can' => ['update' => true], 'viewing' => null])
            ->and(textPage($document)['document']['version'])->toBe(1);
    });

    it('saves every change as a new version', function () {
        $document = newText();

        saveText($document, ['body' => textDoc('Erste Fassung')])->assertSessionHasNoErrors();
        saveText($document->refresh(), ['title' => 'Argumente', 'body' => textDoc('Zweite Fassung')])->assertSessionHasNoErrors();

        $document->refresh();
        expect($document->version)->toBe(3)
            ->and($document->title)->toBe('Argumente')
            ->and($document->body_html)->toBe('<p>Zweite Fassung</p>')
            ->and($document->updated_by)->toBe($this->editor->id)
            ->and($document->versions()->pluck('version')->all())->toBe([3, 2, 1]);
    });

    it('keeps no version of a save that changes nothing', function () {
        $document = newText();
        saveText($document, ['body' => textDoc('Text')]);
        saveText($document->refresh(), ['body' => textDoc('Text')])->assertSessionHasNoErrors();

        expect($document->refresh()->version)->toBe(2);
    });

    it('refuses to overwrite what someone else saved in between', function () {
        $document = newText();
        $startedFrom = $document->version;

        saveText($document, ['body' => textDoc('Ottos Fassung')], $this->other)->assertSessionHasNoErrors();
        saveText($document, ['body' => textDoc('Evas Fassung'), 'version' => $startedFrom])
            ->assertSessionHasErrors('version');

        $document->refresh();
        expect($document->body_html)->toBe('<p>Ottos Fassung</p>')
            ->and($document->version)->toBe(2)
            ->and(session('errors')->first('version'))->toContain('Otto Anders');
    });

    it('accepts headings, tables and links, but nothing else', function () {
        $document = newText();
        $body = ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 1], 'content' => [['type' => 'text', 'text' => 'Ziel']]],
            ['type' => 'table', 'content' => [
                ['type' => 'tableRow', 'content' => [['type' => 'tableHeader', 'attrs' => ['colspan' => 2], 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Kopf']]]]]]],
                ['type' => 'tableRow', 'content' => [['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'a', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://parlament.ch']]]]]]]]]],
            ]],
        ]];

        saveText($document, ['body' => $body])->assertSessionHasNoErrors();
        expect($document->refresh()->body_html)->toContain('<h2>Ziel</h2>')
            ->toContain('<th colspan="2"><p>Kopf</p></th>')
            ->toContain('<a href="https://parlament.ch"');

        saveText($document, ['body' => ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['src' => 'x']]]]])->assertSessionHasErrors('body');
        saveText($document, ['body' => ['type' => 'doc', 'content' => [['type' => 'heading', 'attrs' => ['level' => 5]]]]])->assertSessionHasErrors('body');
    });

    it('keeps headings and tables out of comments', function () {
        (new TiptapRenderer)->render(['type' => 'doc', 'content' => [['type' => 'heading', 'attrs' => ['level' => 1], 'content' => [['type' => 'text', 'text' => 'x']]]]]);
    })->throws(InvalidRichTextException::class);

    it('is for editors', function () {
        $document = newText();
        $viewer = memberOf($this->workspace, WorkspaceRole::Viewer);

        saveText($document, [], $viewer)->assertForbidden();
        $this->actingAs($viewer);
        expect(textPage($document)['can']['update'])->toBeFalse();
        $this->post(route('workspaces.affairs.documents.store', [$this->workspace, $this->affair]), ['kind' => 'text', 'title' => 'X'])->assertForbidden();
    });
});

describe('versions', function () {
    it('shows an old version and restores it as a new one', function () {
        $document = newText();
        saveText($document, ['body' => textDoc('Alt')]);
        saveText($document->refresh(), ['body' => textDoc('Neu')]);

        expect(textPage($document, ['version' => 2])['viewing'])->toMatchArray(['version' => 2, 'html' => '<p>Alt</p>'])
            ->and(textPage($document)['versions'])->toHaveCount(3);

        $this->post(route('workspaces.affairs.documents.restore', [$this->workspace, $this->affair, $document, 2]))->assertRedirect();

        $document->refresh();
        $latest = $document->versions()->first();
        expect($document->version)->toBe(4)
            ->and($document->body_html)->toBe('<p>Alt</p>')
            ->and($latest->restored_from)->toBe(2)
            ->and(Activity::query()->where('event', 'document.restored')->sole()->properties['version'])->toBe(2);
    });

    it('finds no version of another document', function () {
        $document = newText();
        $other = newText('Anderes');
        saveText($other, ['body' => textDoc('x')]);

        $this->post(route('workspaces.affairs.documents.restore', [$this->workspace, $this->affair, $document, 2]))->assertNotFound();
    });
});

describe('briefing', function () {
    it('pins one text per affair and shows it on the overview', function () {
        $first = newText('Briefing');
        saveText($first, ['body' => textDoc('Kernanliegen')]);
        $second = newText('Neues Briefing');
        $pin = fn (AffairDocument $d, bool $pinned) => $this->put(route('workspaces.affairs.documents.briefing', [$this->workspace, $this->affair, $d]), ['pinned' => $pinned]);

        $pin($first, true)->assertRedirect();
        $overview = fn () => $this->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))->viewData('page')['props']['affair'];
        expect($overview()['briefing'])->toMatchArray(['id' => $first->id, 'html' => '<p>Kernanliegen</p>']);

        $pin($second, true);
        expect($first->refresh()->is_briefing)->toBeFalse()
            ->and($overview()['briefing']['id'])->toBe($second->id);

        $pin($second, false);
        expect($overview()['briefing'])->toBeNull();
    });

    it('turns every non-empty summary into a pinned Briefing', function () {
        // The column is gone since 1.0.0 (D-112): bring it back for the old migration.
        $drop = include base_path('database/migrations/2027_01_05_100001_drop_affairs_summary.php');
        $drop->down();
        $migration = include base_path('database/migrations/2026_12_24_100001_add_text_documents.php');
        $migration->down();
        $this->affair->forceFill(['summary' => "Erster Absatz\nmit Umbruch\n\nZweiter Absatz"])->save();
        Affair::factory()->create(['workspace_id' => $this->workspace->id, 'summary' => '   ']);
        $migration->up();

        $briefing = AffairDocument::query()->sole();
        expect($briefing->title)->toBe('Briefing')
            ->and($briefing->is_briefing)->toBeTrue()
            ->and($briefing->affair_id)->toBe($this->affair->id)
            ->and($briefing->body_html)->toBe('<p>Erster Absatz<br>mit Umbruch</p><p>Zweiter Absatz</p>')
            ->and(AffairDocumentVersion::query()->sole()->version)->toBe(1);

        $drop->up();
    });
});

describe('guests and Markdown', function () {
    it('lets guests read the current text and download it, nothing more', function () {
        $document = newText();
        saveText($document, ['body' => textDoc('Für Gäste')]);
        $link = InviteLink::factory()->forAffair($this->affair)->create(['created_by' => $this->editor->id]);
        Guest::factory()->through($link)->withSession(str_repeat('g', 48))->create();
        auth()->logout();
        $this->withCookie(GuestSession::COOKIE, str_repeat('g', 48));

        $props = $this->get(route('guest.documents.show', [$this->affair, $document]))->assertOk()->viewData('page')['props'];
        expect($props['document']['html'])->toBe('<p>Für Gäste</p>')
            ->and($props['versions'])->toBe([])
            ->and($props['document']['updatedBy'])->toBeNull()
            ->and($props['can']['update'])->toBeFalse();

        $this->get(route('guest.documents.show', [$this->affair, $document, 'version' => 1]))
            ->assertOk()->assertInertia(fn ($page) => $page->where('viewing', null));
        $this->get(route('guest.documents.markdown', [$this->affair, $document]))->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertSee('Für Gäste');
    });

    it('downloads a text as Markdown', function () {
        $document = newText('Unser Argumentarium');
        saveText($document, ['body' => textDoc('Hallo')]);

        $this->get(route('workspaces.affairs.documents.markdown', [$this->workspace, $this->affair, $document]))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="unser-argumentarium.md"');
    });

    it('writes headings, lists, tables, marks and links', function () {
        $text = fn (string $t, array $marks = []) => ['type' => 'text', 'text' => $t, ...($marks ? ['marks' => $marks] : [])];
        $p = fn (array ...$content) => ['type' => 'paragraph', 'content' => $content];
        $cell = fn (string $type, string $t) => ['type' => $type, 'content' => [$p($text($t))]];

        $markdown = TiptapMarkdown::convert(['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 1], 'content' => [$text('Ziel')]],
            $p($text('fett', [['type' => 'bold']]), $text(' und '), $text('Link', [['type' => 'link', 'attrs' => ['href' => 'https://parlament.ch']]]), $text(' 5*3')),
            ['type' => 'bulletList', 'content' => [
                ['type' => 'listItem', 'content' => [$p($text('eins')), ['type' => 'orderedList', 'content' => [['type' => 'listItem', 'content' => [$p($text('a'))]]]]]],
                ['type' => 'listItem', 'content' => [$p($text('zwei'))]],
            ]],
            ['type' => 'blockquote', 'content' => [$p($text('Zitat'))]],
            ['type' => 'table', 'content' => [
                ['type' => 'tableRow', 'content' => [$cell('tableHeader', 'Partei'), $cell('tableHeader', 'Ja|Nein')]],
                ['type' => 'tableRow', 'content' => [$cell('tableCell', 'SP'), $cell('tableCell', '40')]],
            ]],
        ]]);

        expect($markdown)->toBe(implode("\n", [
            '## Ziel',
            '',
            '**fett** und [Link](https://parlament.ch) 5\*3',
            '',
            '- eins',
            '  1. a',
            '- zwei',
            '',
            '> Zitat',
            '',
            '| Partei | Ja\|Nein |',
            '| --- | --- |',
            '| SP | 40 |',
            '',
        ]));
    });
});
