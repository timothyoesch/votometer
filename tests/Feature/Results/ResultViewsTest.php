<?php

use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Models\Affair;
use App\Models\Parliament\Committee;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Vote;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeParliament;

// A result in the views of a vote, as on the day of the vote (D-097).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 10:00'));
    $this->parliament = FakeParliament::make()->withFormerMembers()->fake();
    SyncParliamentMembersJob::dispatchSync();

    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $official = OfficialAffair::query()->create(['parl_business_id' => 20210426, 'short_number' => '21.426', 'title_de' => 'Geschäft 21.426']);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id, 'official_affair_id' => $official->id, 'short_number' => '21.426']);

    // NR vote 33896 of 20.12.2024.
    $this->actingAs($this->editor)->post(route('workspaces.affairs.results.store', [$this->workspace, $this->affair]), [
        'council' => 'NR', 'source_id' => '33896', 'title' => 'Fristverlängerung', 'majority_rule' => 'simple',
    ])->assertRedirect();
    $this->result = Result::query()->sole();
    $this->christ = Person::query()->where('person_number', 4252)->sole();

    // Katja Christ and Roland Büchel swap seats 1 and 4 after the vote.
    $this->travel(1)->day();
    $this->parliament->transform('SeatOrganisationNr', function (array $body) {
        foreach ($body['d']['results'] as &$row) {
            $row['SeatNumber'] = match ($row['PersonNumber']) {
                4252 => 4,
                4025 => 1,
                default => $row['SeatNumber'],
            };
        }

        return $body;
    })->fake();
    SyncParliamentMembersJob::dispatchSync();
});

function resultPage(): array
{
    return test()->get(route('workspaces.affairs.results.show', [test()->workspace, test()->affair, test()->result]))
        ->assertOk()->viewData('page')['props'];
}

it('shows everyone who took part with decision, seat and committees of the vote day', function () {
    $props = resultPage();
    $members = collect($props['members'])->keyBy('id');
    $christ = $members[$this->christ->id];

    expect($props['members'])->toHaveCount(200)
        ->and($christ['decision'])->toBeIn(['yes', 'no', 'abstain', 'absent', 'excused', 'present', 'president'])
        ->and($christ['seat'])->toBe(1)
        ->and($christ['canton'])->toBe('BS')
        ->and($christ['parlGroup']['abbreviation'])->not->toBeEmpty()
        ->and($christ['committees'])->toBeArray()
        ->and($props['seatMap']['seats'])->toHaveCount(200)
        ->and($members->where('isPresident', true))->toHaveCount(1);
});

it('offers the council\'s main permanent committees only', function () {
    $committees = collect(resultPage()['committees']);

    expect($committees)->not->toBeEmpty();
    foreach (Committee::query()->whereIn('id', $committees->pluck('id'))->get() as $committee) {
        expect($committee->council)->toBe(Council::NR)
            ->and($committee->type)->toBe(Committee::TYPE_PERMANENT)
            ->and($committee->is_subcommittee)->toBeFalse();
    }
    expect($committees->pluck('name')->all())->each->not->toContain('Subkommission');
});

it('shows a scenario with the seats of its roster day', function () {
    $seat = fn (string $day) => collect($this->get(route('workspaces.affairs.votes.show', [
        $this->workspace, $this->affair, Vote::factory()->for_($this->affair)->create(['roster_date' => $day]),
    ]))->assertOk()->viewData('page')['props']['members'])->firstWhere('id', $this->christ->id)['seat'];

    expect($seat('2026-12-12'))->toBe(1)
        ->and($seat('2026-12-13'))->toBe(4);
});

it('works for viewers too (guests: ResultTest)', function () {
    $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer));

    expect(resultPage()['members'])->toHaveCount(200);
});
