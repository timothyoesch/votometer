<?php

use App\Enums\Council;
use App\Enums\Stance;
use App\Enums\VoteStatus;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Parliament\Committee;
use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\CouncilMembership;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use App\Tally\VoteRosters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Kommissions-Entscheide (D-106): roster with substitutes, the chair who
 * votes and breaks a tie, and the official totals.
 */

beforeEach(function () {
    $this->workspace = Workspace::factory()->create(['committee_work' => true]);
    $this->editor = User::factory()->withTwoFactor()->withCommitteeAgreement()->create();
    $this->workspace->addMember($this->editor, WorkspaceRole::Editor);

    [$this->wbk, $this->members] = kcCommittee('WBK-N', 5);
    // Chair, vice chair and three members.
    [$this->chair, $this->vice] = $this->members;
    $this->circle = circleIn($this->workspace, 'Bildung', [$this->wbk], [$this->editor]);

    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt', 'roster_date' => today()->toDateString(), 'our_position' => 'yes']);
    $this->vote->forceFill(['committee_id' => $this->wbk->id])->save();
    $this->outsider = CouncilMembership::factory()->create(['council' => Council::NR])->person_id;
});

/**
 * A Kommission of today's council members: chair, vice chair, members.
 *
 * @return array{0: Committee, 1: list<int>}
 */
function kcCommittee(string $abbreviation, int $size, ?Committee $main = null, Council $council = Council::NR): array
{
    static $number = 500;
    $committee = Committee::query()->create([
        'parl_number' => ++$number, 'abbreviation' => $abbreviation, 'name_de' => "Kommission {$abbreviation}",
        'council' => $council, 'main_committee_number' => $main?->parl_number,
    ]);
    $people = [];
    for ($i = 0; $i < $size; $i++) {
        $people[] = $person = CouncilMembership::factory()->create(['council' => $council])->person_id;
        kcMembership($committee, $person, match ($i) {
            0 => 2,
            1 => 6,
            default => 1,
        });
    }

    return [$committee, $people];
}

function kcMembership(Committee $committee, int $person, int $function = 1, ?string $until = null): void
{
    CommitteeMembership::query()->create([
        'parl_id' => (string) Str::uuid(), 'person_id' => $person, 'committee_id' => $committee->id,
        'function_code' => $function, 'start_date' => '2023-12-04', 'end_date' => $until,
    ]);
}

function kcUrl(string $name): string
{
    return route("workspaces.affairs.votes.{$name}", [test()->workspace, test()->affair, test()->vote]);
}

function kcPage(): array
{
    return test()->actingAs(test()->editor)->get(kcUrl('show'))->assertOk()->viewData('page')['props'];
}

function kcSubstitute(int $person, int $substitute): TestResponse
{
    return test()->actingAs(test()->editor)->post(kcUrl('substitutions.store'), ['person_id' => $person, 'substitute_person_id' => $substitute]);
}

function kcResult(array $data): TestResponse
{
    return test()->actingAs(test()->editor)->put(kcUrl('committee-result.update'), $data);
}

/**
 * @param  array<int, Stance>  $stances
 */
function kcAssess(array $stances): void
{
    $scenario = app(ScenarioRoster::class)->mainScenario(test()->vote, test()->editor);
    app(AssessmentService::class)->apply($scenario, array_map(
        fn (int $person, Stance $stance) => new AssessmentChange($person, $stance),
        array_keys($stances), $stances,
    ), test()->editor);
}

describe('the roster', function () {
    it('is the Kommission on the roster day, presided by its chair', function () {
        // A standing substitute (function 12) and a former member don't count.
        kcMembership($this->wbk, CouncilMembership::factory()->create(['council' => Council::NR])->person_id, 12);
        kcMembership($this->wbk, CouncilMembership::factory()->create(['council' => Council::NR])->person_id, 1, '2025-12-31');

        $roster = app(VoteRosters::class)->for($this->vote);

        expect($roster->personIds())->toEqualCanonicalizing($this->members)
            ->and($roster->size)->toBe(5)
            ->and($roster->presidingId)->toBe($this->chair)
            ->and($roster->chairVotes)->toBeTrue();
    });

    it('shows the Kommission on the Entscheid page, without a seating chart', function () {
        $props = kcPage();

        expect($props['members'])->toHaveCount(5)
            ->and(collect($props['members'])->firstWhere('isPresident', true)['id'])->toBe($this->chair)
            ->and($props['seatMap'])->toBeNull()
            ->and($props['tally']['chair_votes'])->toBeTrue()
            ->and($props['tally']['size'])->toBe(5)
            ->and($props['committeeRoster']['presidingId'])->toBe($this->chair)
            ->and($props['committeeRoster']['allowsSubstitutes'])->toBeTrue()
            ->and($props['can']['enterCommitteeResult'])->toBeTrue();
    });

    it('counts the chair, who breaks a tie', function () {
        [, $vice, $a, $b, $c] = $this->members;
        kcAssess([$this->chair => Stance::Yes, $vice => Stance::Yes, $a => Stance::No, $b => Stance::No, $c => Stance::Abstain]);

        expect(kcPage()['tally'])
            ->members->toBe(5)
            ->headline->toMatchArray(['yes' => 2, 'no' => 2, 'abstain' => 1])
            ->expected->toMatchArray(['result' => 'accepted', 'by_president' => true]);
    });
});

describe('substitutes (GRN Art. 18, GRS Art. 14)', function () {
    it('puts the substitute in place of the member, in every scenario', function () {
        $absent = $this->members[3];
        kcPage();
        kcSubstitute($absent, $this->outsider)->assertSessionHasNoErrors();

        $rows = Assessment::query()->whereHas('scenario', fn ($q) => $q->where('vote_id', $this->vote->id))->get()->keyBy('person_id');
        expect($rows[$absent]->off_roster)->toBeTrue()
            ->and($rows[$this->outsider]->off_roster)->toBeFalse();

        $props = kcPage();
        expect(collect($props['members'])->pluck('id')->all())->toContain($this->outsider)->not->toContain($absent)
            ->and(collect($props['members'])->firstWhere('id', $this->outsider)['standsInFor'])->not->toBeNull()
            ->and($props['tally']['size'])->toBe(5)
            ->and($props['committeeRoster']['substitutions'])->toHaveCount(1);

        // Removed again: the member is back.
        $this->delete(kcUrl('substitutions.destroy'), ['person_id' => $absent])->assertSessionHasNoErrors();
        expect(app(VoteRosters::class)->for($this->vote)->personIds())->toContain($absent)->not->toContain($this->outsider);
    });

    it('lets the vice chair preside when the chair is substituted', function () {
        kcSubstitute($this->chair, $this->outsider)->assertSessionHasNoErrors();

        expect(app(VoteRosters::class)->for($this->vote)->presidingId)->toBe($this->vice);
    });

    it('refuses members of the Kommission, people taken already, and non-members', function () {
        kcSubstitute($this->members[3], $this->members[4])->assertSessionHasErrors('substitute_person_id');
        kcSubstitute($this->outsider, CouncilMembership::factory()->create(['council' => Council::NR])->person_id)->assertSessionHasErrors('person_id');

        kcSubstitute($this->members[3], $this->outsider)->assertSessionHasNoErrors();
        kcSubstitute($this->members[4], $this->outsider)->assertSessionHasErrors('substitute_person_id');
        kcSubstitute($this->members[3], CouncilMembership::factory()->create(['council' => Council::NR])->person_id)->assertSessionHasErrors('person_id');
    });

    it('allows none in the GPK and its Subkommissionen', function () {
        [$gpk] = kcCommittee('GPK-N', 3);
        [$sub] = kcCommittee('GPK-N EDA/VBS', 3, $gpk);
        circleIn($this->workspace, 'Aufsicht', [$gpk, $sub], [$this->editor]);

        foreach ([$gpk, $sub] as $committee) {
            $this->vote->forceFill(['committee_id' => $committee->id])->save();
            expect(VoteRosters::allowsSubstitutes($committee))->toBeFalse()
                ->and(app(VoteRosters::class)->substituteCandidates($this->vote->fresh()))->toBeEmpty();
            kcSubstitute(app(VoteRosters::class)->for($this->vote->fresh())->personIds()[2], $this->outsider)
                ->assertSessionHasErrors('substitute_person_id');
        }
    });

    it('takes substitutes in a Subkommission only from its Kommission, except in the FK-N', function () {
        [$sub, $subMembers] = kcCommittee('WBK-N SUBKO 1', 3, $this->wbk);
        circleIn($this->workspace, 'Sub', [$sub], [$this->editor]);
        $this->vote->forceFill(['committee_id' => $sub->id])->save();

        // Not in the WBK-N: refused. In the WBK-N, not in the Subkommission: fine.
        kcSubstitute($subMembers[2], $this->outsider)->assertSessionHasErrors('substitute_person_id');
        kcSubstitute($subMembers[2], $this->members[4])->assertSessionHasNoErrors();

        [$fk] = kcCommittee('FK-N', 3);
        [$fkSub, $fkMembers] = kcCommittee('FK-N S1', 3, $fk);
        circleIn($this->workspace, 'Finanzen', [$fkSub], [$this->editor]);
        $this->vote->forceFill(['committee_id' => $fkSub->id])->save();
        $this->vote->substitutions()->delete();

        kcSubstitute($fkMembers[2], $this->outsider)->assertSessionHasNoErrors();
    });

    it('lets the user choose who presides', function () {
        $this->actingAs($this->editor)->put(kcUrl('presiding.update'), ['presiding_person_id' => $this->members[2]])->assertSessionHasNoErrors();
        expect(app(VoteRosters::class)->for($this->vote->fresh())->presidingId)->toBe($this->members[2]);

        $this->put(kcUrl('presiding.update'), ['presiding_person_id' => $this->outsider])->assertSessionHasErrors('presiding_person_id');

        $this->put(kcUrl('presiding.update'), ['presiding_person_id' => null])->assertSessionHasNoErrors();
        expect(app(VoteRosters::class)->for($this->vote->fresh())->presidingId)->toBe($this->chair);
    });

    it('is only for editors of a Kommissions-Entscheid', function () {
        $viewer = User::factory()->withTwoFactor()->withCommitteeAgreement()->create();
        $this->workspace->addMember($viewer, WorkspaceRole::Viewer);
        $this->circle->members()->attach($viewer->id);

        $this->actingAs($viewer)->post(kcUrl('substitutions.store'), ['person_id' => $this->members[3], 'substitute_person_id' => $this->outsider])->assertForbidden();
        $this->actingAs($viewer)->put(kcUrl('committee-result.update'), ['yes' => 1, 'no' => 0, 'abstain' => 0])->assertForbidden();

        $council = Vote::factory()->for_($this->affair)->create(['council' => Council::NR]);
        $this->actingAs($this->editor)
            ->put(route('workspaces.affairs.votes.committee-result.update', [$this->workspace, $this->affair, $council]), ['yes' => 1, 'no' => 0, 'abstain' => 0])
            ->assertForbidden();
    });
});

describe('the result: official totals only', function () {
    it('needs the outcome only on a tie, and freezes the scenarios', function () {
        kcAssess([$this->chair => Stance::Yes, $this->vice => Stance::No]);

        kcResult(['yes' => 2, 'no' => 2, 'abstain' => 1])->assertSessionHasErrors('outcome');
        kcResult(['yes' => 4, 'no' => 2, 'abstain' => 0])->assertSessionHasErrors('yes');
        kcResult(['yes' => 2, 'no' => 2, 'abstain' => 1, 'outcome' => 'accepted'])->assertSessionHasNoErrors();

        $vote = $this->vote->fresh();
        expect($vote)
            ->committee_yes->toBe(2)->committee_no->toBe(2)->committee_abstain->toBe(1)
            ->committee_outcome->toBe('accepted')
            ->status->toBe(VoteStatus::Entschieden)
            ->and($vote->hasResult())->toBeTrue();

        $props = kcPage();
        expect($props['committeeResult'])->toMatchArray(['yes' => 2, 'no' => 2, 'abstain' => 1, 'outcome' => 'accepted', 'forUs' => true])
            // The chair broke the expected tie.
            ->and($props['committeeResult']['expected'])->toBe(['yes' => 1, 'no' => 1, 'result' => 'accepted'])
            ->and($props['can']['assess'])->toBeFalse()
            ->and($props['committeeRoster']['canManage'])->toBeFalse();

        // Frozen: no more changes to the count or the roster.
        kcSubstitute($this->members[3], $this->outsider)->assertForbidden();
    });

    it('derives the outcome from the totals otherwise', function () {
        kcResult(['yes' => 1, 'no' => 3, 'abstain' => 0, 'outcome' => 'accepted'])->assertSessionHasNoErrors();

        expect($this->vote->fresh()->committee_outcome)->toBe('rejected');
    });

    it('can be removed, which unfreezes the scenarios', function () {
        kcResult(['yes' => 3, 'no' => 1, 'abstain' => 1])->assertSessionHasNoErrors();
        $this->delete(kcUrl('committee-result.destroy'))->assertSessionHasNoErrors();

        $vote = $this->vote->fresh();
        expect($vote->hasResult())->toBeFalse()
            ->and($vote->status)->toBe(VoteStatus::Geplant)
            ->and(kcPage()['can']['assess'])->toBeTrue();
    });

    it('logs only IDs', function () {
        kcSubstitute($this->members[3], $this->outsider)->assertSessionHasNoErrors();
        kcResult(['yes' => 3, 'no' => 1, 'abstain' => 1])->assertSessionHasNoErrors();

        $events = Activity::query()->whereIn('description', ['vote.substitution_added', 'vote.committee_result_entered'])->get();
        expect($events)->toHaveCount(2)
            ->and($events->firstWhere('description', 'vote.substitution_added')->properties->all())
            ->toBe(['via' => 'web', 'person_id' => $this->members[3], 'substitute_person_id' => $this->outsider]);
    });
});

it('decides a Kommissions-Entscheid by a simple majority', function () {
    $this->actingAs($this->editor)->post(route('workspaces.affairs.votes.store', [$this->workspace, $this->affair]), [
        'council' => 'NR', 'type' => 'abstimmung', 'status' => 'geplant', 'title' => 'Ausgabenbremse?', 'kind' => 'gesamt',
        'our_position' => 'yes', 'majority_rule' => 'absolute_members', 'decider' => 'committee', 'committee_id' => $this->wbk->id,
    ])->assertSessionHasNoErrors();

    expect(Vote::query()->where('title', 'Ausgabenbremse?')->sole()->majority_rule->value)->toBe('simple');
});
