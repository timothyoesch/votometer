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
