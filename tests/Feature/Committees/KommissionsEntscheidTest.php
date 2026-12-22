<?php

use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Result;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\OfficialResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Creating a Kommissions-Entscheid (D-103): only Kommissionen of the user's
 * Kreise, only with Kommissionsarbeit on; who decides is fixed afterwards.
 */

beforeEach(function () {
    $this->workspace = Workspace::factory()->create(['committee_work' => true]);
    $this->spk = kommission('SPK-N', Council::NR);
    $this->wak = kommission('WAK-S', Council::SR);
    $this->editor = User::factory()->withTwoFactor()->withCommitteeAgreement()->create();
    $this->workspace->addMember($this->editor, WorkspaceRole::Editor);
    circleIn($this->workspace, 'Staatspolitik', [$this->spk], [$this->editor]);
    // A Kreis of someone else.
    circleIn($this->workspace, 'Wirtschaft', [$this->wak]);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
});

function kdPayload(array $data = []): array
{
    return [
        'council' => 'SR', 'type' => 'abstimmung', 'status' => 'geplant', 'title' => 'Eintreten in der Kommission',
        'kind' => 'eintreten', 'our_position' => 'yes', 'majority_rule' => 'simple',
        'decider' => 'committee', 'committee_id' => test()->spk->id, ...$data,
    ];
}

function kdStore(array $data = [], ?User $user = null): TestResponse
{
    return test()->actingAs($user ?? test()->editor)
        ->post(route('workspaces.affairs.votes.store', [test()->workspace, test()->affair]), kdPayload($data));
}

function kdCommitteeOptions(?User $user = null): array
{
    $props = test()->actingAs($user ?? test()->editor)
        ->get(route('workspaces.affairs.votes.create', [test()->workspace, test()->affair]))
        ->assertOk()->viewData('page')['props'];

    return $props['options']['committees'];
}

it('offers only Kommissionen of the user\'s Kreise, with the Kreise that see it', function () {
    expect(kdCommitteeOptions())->toBe([[
        'value' => (string) $this->spk->id, 'label' => 'SPK-N', 'description' => 'Kommission SPK-N', 'council' => 'NR', 'circles' => ['Staatspolitik'],
    ]]);
});

it('offers none without access or without Kommissionsarbeit', function () {
    $owner = User::factory()->withTwoFactor()->withCommitteeAgreement()->create();
    $this->workspace->addMember($owner, WorkspaceRole::Owner);
    expect(kdCommitteeOptions($owner))->toBe([]);

    $withoutAgreement = User::factory()->withTwoFactor()->create();
    $this->workspace->addMember($withoutAgreement, WorkspaceRole::Editor);
    $this->workspace->circles()->first()->members()->attach($withoutAgreement->id);
    expect(kdCommitteeOptions($withoutAgreement))->toBe([]);

    $this->workspace->update(['committee_work' => false]);
    expect(kdCommitteeOptions())->toBe([]);
});

it('creates a Kommissions-Entscheid in the Kommission\'s council, audited with IDs', function () {
    kdStore()->assertSessionHasNoErrors()->assertRedirect();

    $vote = Vote::query()->sole();
    expect($vote->committee_id)->toBe($this->spk->id)
        ->and($vote->council)->toBe(Council::NR);

    $logged = Activity::query()->where('description', 'vote.created')->sole();
    expect($logged->properties->get('committee_id'))->toBe($this->spk->id)
        ->and($logged->properties->has('title'))->toBeFalse();
});

it('refuses Kommissionen outside the user\'s Kreise, and users without access', function () {
    kdStore(['committee_id' => $this->wak->id])->assertSessionHasErrors('committee_id');

    $outsider = User::factory()->withTwoFactor()->withCommitteeAgreement()->create();
    $this->workspace->addMember($outsider, WorkspaceRole::Editor);
    kdStore([], $outsider)->assertSessionHasErrors('committee_id');

    expect(Vote::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuses a Kommission that no longer decides', function () {
    $this->spk->memberships()->update(['end_date' => '2025-12-31']);

    kdStore()->assertSessionHasErrors('committee_id');
});

it('refuses Minderheitsanträge and Schlussabstimmungen in a Kommission', function (string $kind) {
    kdStore(['kind' => $kind])->assertSessionHasErrors('kind');
})->with(['minderheit', 'schluss']);

it('keeps who decides once the Entscheid exists', function () {
    kdStore()->assertSessionHasNoErrors();
    $vote = Vote::query()->sole();

    $this->patch(route('workspaces.affairs.votes.update', [$this->workspace, $this->affair, $vote]), kdPayload([
        'decider' => 'council', 'committee_id' => null, 'council' => 'SR', 'title' => 'Neu',
    ]))->assertSessionHasNoErrors();

    expect($vote->fresh())
        ->title->toBe('Neu')
        ->committee_id->toBe($this->spk->id)
        ->council->toBe(Council::NR);

    // And a council Entscheid stays one.
    $council = Vote::factory()->for_($this->affair)->create(['council' => Council::SR, 'kind' => 'gesamt']);
    $this->patch(route('workspaces.affairs.votes.update', [$this->workspace, $this->affair, $council]), kdPayload())
        ->assertSessionHasNoErrors();
    expect($council->fresh()->committee_id)->toBeNull();
});

it('shows the Kommission on the edit form, without a choice', function () {
    kdStore()->assertSessionHasNoErrors();

    $this->get(route('workspaces.affairs.votes.edit', [$this->workspace, $this->affair, Vote::query()->sole()]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('options.committees', [])
            ->where('vote.committee.abbreviation', 'SPK-N')
            ->where('vote.committee.circles', ['Staatspolitik']));
});

it('never links a roll call to a Kommissions-Entscheid', function () {
    kdStore()->assertSessionHasNoErrors();
    $vote = Vote::query()->sole();

    expect(fn () => app(OfficialResultService::class)->link($vote, new Result, $this->editor))
        ->toThrow(LogicException::class);
});
