<?php

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\OurPosition;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialBill;
use App\Models\Vote;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00'));
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->actingAs($this->editor);
});

function votePayload(array $overrides = []): array
{
    return [
        'council' => 'NR',
        'title' => 'Gesamtabstimmung',
        'kind' => 'gesamt',
        'our_position' => 'yes',
        'majority_rule' => 'simple',
        ...$overrides,
    ];
}

it('creates votes for the National Council and the Council of States (Phase 3 acceptance)', function (string $council) {
    $this->post(route('workspaces.affairs.votes.store', [$this->workspace, $this->affair]), votePayload([
        'council' => $council,
        'planned_date' => '2026-12-16',
    ]))->assertRedirect(route('workspaces.affairs.show', [$this->workspace, $this->affair]));

    $vote = Vote::query()->sole();
    expect($vote->council)->toBe(Council::from($council))
        ->and($vote->workspace_id)->toBe($this->workspace->id)
        // Default roster day: the planned date.
        ->and($vote->roster_date->toDateString())->toBe('2026-12-16');
})->with(['NR', 'SR']);

it('uses today as roster day without a planned date, unless one is given', function () {
    $this->post(route('workspaces.affairs.votes.store', [$this->workspace, $this->affair]), votePayload());
    $this->post(route('workspaces.affairs.votes.store', [$this->workspace, $this->affair]), votePayload(['roster_date' => '2026-12-08']));

    expect(Vote::query()->orderBy('position')->pluck('roster_date')->map->toDateString()->all())
        ->toBe(['2026-12-12', '2026-12-08']);
});

it('stores our position and the majority rule', function () {
    $this->post(route('workspaces.affairs.votes.store', [$this->workspace, $this->affair]), votePayload([
        'kind' => 'minderheit',
        'our_position' => 'no',
        'majority_rule' => 'absolute_members',
    ]));

    $vote = Vote::query()->sole();
    expect($vote->our_position)->toBe(OurPosition::No)
        ->and($vote->majority_rule)->toBe(MajorityRule::AbsoluteMembers);
});

it('validates the vote', function () {
    $this->post(route('workspaces.affairs.votes.store', [$this->workspace, $this->affair]), votePayload([
        'council' => 'BR',
        'title' => '',
        'our_position' => 'maybe',
    ]))->assertSessionHasErrors(['council', 'title', 'our_position']);
});

it('only accepts bills of the affair', function () {
    $official = OfficialAffair::query()->create(['parl_business_id' => 1, 'short_number' => '21.426', 'title_de' => 'X']);
    $this->affair->official_affair_id = $official->id;
    $this->affair->save();
    $own = OfficialBill::query()->create(['parl_id' => (string) Str::uuid(), 'official_affair_id' => $official->id, 'bill_number' => 1, 'number' => '21.426-1']);
    $otherAffair = OfficialAffair::query()->create(['parl_business_id' => 2, 'short_number' => '22.001', 'title_de' => 'Y']);
    $foreign = OfficialBill::query()->create(['parl_id' => (string) Str::uuid(), 'official_affair_id' => $otherAffair->id, 'bill_number' => 1, 'number' => '22.001-1']);

    $this->post(route('workspaces.affairs.votes.store', [$this->workspace, $this->affair]), votePayload(['official_bill_id' => $foreign->id]))
        ->assertSessionHasErrors('official_bill_id');
    $this->post(route('workspaces.affairs.votes.store', [$this->workspace, $this->affair]), votePayload(['official_bill_id' => $own->id]))
        ->assertSessionHasNoErrors();
});

it('edits, reorders and deletes votes', function () {
    $first = Vote::factory()->for_($this->affair)->create(['title' => 'Eintreten', 'position' => 1]);
    $second = Vote::factory()->for_($this->affair)->create(['title' => 'Gesamt', 'position' => 2]);

    $this->patch(route('workspaces.affairs.votes.update', [$this->workspace, $this->affair, $first]), votePayload(['title' => 'Eintreten NR']))
        ->assertSessionHasNoErrors();
    expect($first->refresh()->title)->toBe('Eintreten NR');

    $this->post(route('workspaces.affairs.votes.move', [$this->workspace, $this->affair, $second]), ['direction' => 'up']);
    expect($this->affair->votes()->pluck('title')->all())->toBe(['Gesamt', 'Eintreten NR']);

    $this->delete(route('workspaces.affairs.votes.destroy', [$this->workspace, $this->affair, $first]))->assertRedirect();
    expect($this->affair->votes()->pluck('title')->all())->toBe(['Gesamt'])
        ->and(Vote::withTrashed()->count())->toBe(2);
});

it('does not let viewers manage votes', function () {
    $vote = Vote::factory()->for_($this->affair)->create();
    $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer));

    $this->get(route('workspaces.affairs.votes.create', [$this->workspace, $this->affair]))->assertForbidden();
    $this->post(route('workspaces.affairs.votes.store', [$this->workspace, $this->affair]), votePayload())->assertForbidden();
    $this->delete(route('workspaces.affairs.votes.destroy', [$this->workspace, $this->affair, $vote]))->assertForbidden();
});

it('returns 404 for a vote of another affair', function () {
    $otherAffair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $vote = Vote::factory()->for_($otherAffair)->create();

    $this->get(route('workspaces.affairs.votes.edit', [$this->workspace, $this->affair, $vote]))->assertNotFound();
});
