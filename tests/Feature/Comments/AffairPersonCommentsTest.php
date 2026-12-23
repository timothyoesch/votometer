<?php

use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Comment;
use App\Models\Parliament\Canton;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialVote;
use App\Models\Result;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\ScenarioRoster;
use Illuminate\Foundation\Testing\RefreshDatabase;

// «Betrifft Ratsmitglied» in the Diskussion of an affair (D-098).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => today()->toDateString(), 'title' => 'Gesamtabstimmung']);

    $canton = Canton::query()->create(['parl_number' => 1, 'abbreviation' => 'ZH', 'name_de' => 'Zürich']);
    $this->person = CouncilMembership::factory()->create(['council' => Council::NR, 'canton_id' => $canton->id])->person;
});

function affairProps(): array
{
    return test()->get(route('workspaces.affairs.show', [test()->workspace, test()->affair]))->assertOk()->viewData('page')['props'];
}

it('offers today\'s members and the votes a Haltung can go to', function () {
    // A vote with a result is frozen: no Haltung goes there.
    $frozen = Vote::factory()->for_($this->affair)->create(['council' => Council::SR]);
    $official = OfficialVote::query()->create(['council' => 'SR', 'source' => 'odata', 'source_id' => '1', 'voted_at' => '2026-06-01 10:00', 'yes_count' => 2, 'no_count' => 1]);
    $result = new Result(['title' => 'Eintreten', 'majority_rule' => 'simple']);
    $result->forceFill(['workspace_id' => $this->workspace->id, 'affair_id' => $this->affair->id, 'official_vote_id' => $official->id])->save();
    $frozen->forceFill(['result_id' => $result->id])->save();

    $this->actingAs($this->editor);
    $props = affairProps();

    expect($props['people'])->toHaveCount(1)
        ->and($props['people'][0])->toMatchArray([
            'value' => (string) $this->person->id,
            'label' => "{$this->person->last_name} {$this->person->first_name}",
        ])
        ->and($props['people'][0]['description'])->toContain('ZH')->toContain('NR')
        ->and($props['resultingVotes'])->toBe([['id' => $this->vote->id, 'label' => 'NR – Gesamtabstimmung']])
        ->and($props['options']['stances'])->toHaveKey('lean_yes')
        ->and($props['options']['channels'])->not->toBeEmpty();

    $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer));
    expect(affairProps()['resultingVotes'])->toBe([]);
});

it('logs a contact about a member from the Diskussion, with the resulting Haltung', function () {
    $this->actingAs($this->editor)->post(route('workspaces.affairs.comments.store', [$this->workspace, $this->affair]), [
        'subject_type' => 'person',
        'subject_id' => (string) $this->person->id,
        'kind' => 'contact_log',
        'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Kaffee in der Wandelhalle']]]]],
        'contact_date' => today()->toDateString(),
        'contact_channel' => 'conversation',
        'resulting_stance' => 'lean_yes',
        'resulting_vote_id' => $this->vote->id,
    ])->assertSessionHasNoErrors();

    $comment = Comment::query()->sole();
    $main = app(ScenarioRoster::class)->mainScenario($this->vote);
    expect($comment->affair_id)->toBe($this->affair->id)
        ->and($comment->commentable_type)->toBe('person')
        ->and(Assessment::query()->where('scenario_id', $main->id)->where('person_id', $this->person->id)->sole()->stance->value)->toBe('lean_yes');

    // In the Diskussion, with the member as its subject, and on the person page.
    $feed = affairProps()['comments'];
    expect($feed)->toHaveCount(1)
        ->and($feed[0]['subject'])->toMatchArray(['type' => 'person', 'id' => (string) $this->person->id]);

    $person = $this->get(route('workspaces.people.show', [$this->workspace, $this->person]))->assertOk()->viewData('page')['props'];
    expect(collect($person['comments'])->pluck('id'))->toContain($comment->id);
});

describe('which Entscheide show a comment about a member (D-104)', function () {
    beforeEach(function () {
        $this->other = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => today()->toDateString(), 'title' => 'Eintreten']);
        $this->actingAs($this->editor);
    });

    function aboutMember(string $text, array $data = []): void
    {
        test()->post(route('workspaces.affairs.comments.store', [test()->workspace, test()->affair]), [
            'subject_type' => 'person', 'subject_id' => (string) test()->person->id, 'kind' => 'note',
            'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]],
            ...$data,
        ])->assertSessionHasNoErrors();
    }

    /** @return list<string> */
    function memberCommentsOn(Vote $vote): array
    {
        $comments = test()->get(route('workspaces.affairs.votes.show', [test()->workspace, test()->affair, $vote]))
            ->assertOk()->viewData('page')['props']['comments'];

        return collect($comments)->pluck('html')->map(fn ($html) => strip_tags((string) $html))->sort()->values()->all();
    }

    it('shows a comment from the Diskussion on every Entscheid', function () {
        aboutMember('Für das ganze Geschäft');

        expect(memberCommentsOn($this->vote))->toBe(['Für das ganze Geschäft'])
            ->and(memberCommentsOn($this->other))->toBe(['Für das ganze Geschäft']);
    });

    it('shows a comment from an Entscheid\'s page only there, in the Diskussion and on the person page', function () {
        aboutMember('Nur zur Gesamtabstimmung', ['context_vote_id' => $this->vote->id]);

        expect(Comment::query()->sole()->context_vote_id)->toBe($this->vote->id)
            ->and(memberCommentsOn($this->vote))->toBe(['Nur zur Gesamtabstimmung'])
            ->and(memberCommentsOn($this->other))->toBe([]);
        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))->assertSee('Nur zur Gesamtabstimmung');
        $this->get(route('workspaces.people.show', [$this->workspace, $this->person]))->assertSee('Nur zur Gesamtabstimmung');
    });

    it('gives a contact log with a Haltung to that Entscheid, wherever it was written', function () {
        app(ScenarioRoster::class)->mainScenario($this->other, $this->editor);

        aboutMember('Lehnt Eintreten ab', [
            'kind' => 'contact_log', 'contact_date' => today()->toDateString(), 'contact_channel' => 'conversation',
            'resulting_stance' => 'no', 'resulting_vote_id' => $this->other->id,
        ]);

        expect(Comment::query()->sole()->context_vote_id)->toBe($this->other->id)
            ->and(memberCommentsOn($this->other))->toBe(['Lehnt Eintreten ab'])
            ->and(memberCommentsOn($this->vote))->toBe([])
            ->and(Assessment::query()->where('person_id', $this->person->id)->whereHas('scenario', fn ($q) => $q->where('vote_id', $this->other->id)->where('is_main', true))->sole()->stance->value)->toBe('no');
    });

    it('keeps a reply with its thread', function () {
        aboutMember('Frage', ['context_vote_id' => $this->vote->id]);
        $parent = Comment::query()->sole();

        aboutMember('Antwort', ['parent_id' => $parent->id, 'context_vote_id' => $this->other->id]);

        expect(Comment::query()->where('parent_id', $parent->id)->sole()->context_vote_id)->toBe($this->vote->id);
    });

    it('backfills contact logs with a Haltung', function () {
        $comment = new Comment([
            'affair_id' => $this->affair->id, 'commentable_type' => 'person', 'commentable_id' => (string) $this->person->id, 'kind' => 'contact_log',
            'body_json' => ['type' => 'doc'], 'body_html' => '<p>x</p>', 'body_text' => 'x',
        ]);
        $comment->workspace_id = $this->workspace->id;
        $comment->resulting_vote_id = $this->other->id;
        $comment->setActor('author', $this->editor);
        $comment->save();

        (require database_path('migrations/2026_12_29_100001_backfill_comment_context_from_stance.php'))->up();

        expect($comment->fresh()->context_vote_id)->toBe($this->other->id);
    });
});
