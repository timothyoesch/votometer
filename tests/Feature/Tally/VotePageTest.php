<?php

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\Stance;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Parliament\Person;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\ScenarioRoster;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeParliament;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 10:00'));
    FakeParliament::make()->fake()->syncMembers();

    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => '2026-12-12']);
});

function voteUrl(string $name, array $extra = []): string
{
    return route($name, [test()->workspace, test()->affair, test()->vote, ...$extra]);
}

function mainScenario(): Scenario
{
    return app(ScenarioRoster::class)->mainScenario(test()->vote);
}

function changeStances(array $changes, ?User $as = null): TestResponse
{
    return test()->actingAs($as ?? test()->editor)->postJson(voteUrl('workspaces.affairs.votes.scenarios.assessments.update', [mainScenario()]), ['changes' => $changes]);
}

it('shows the vote with all 200 members, the president and the seat map', function () {
    $this->actingAs($this->editor)
        ->get(voteUrl('workspaces.affairs.votes.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('votes/Show')
            ->has('members', 200)
            ->has('assessments', 200)
            ->has('seatMap.seats', 200)
            ->where('tally.size', 200)
            ->where('tally.members', 200)
            ->where('tally.president.stance', 'unknown')
            ->where('tally.headline.open', 199)
            ->where('can.assess', true));

    $president = Person::query()->where('person_number', 4252)->sole();
    $this->get(voteUrl('workspaces.affairs.votes.show'))
        ->assertInertia(fn ($page) => $page->where(
            'members',
            fn ($members) => collect($members)->firstWhere('id', $president->id)['isPresident'] === true,
        ));
});

it('uses the roster of the vote day (SR on 08.12.2026: 46 with Marco Chiesa)', function () {
    $this->vote->update(['council' => Council::SR, 'roster_date' => '2026-12-08']);

    $this->actingAs($this->editor)
        ->get(voteUrl('workspaces.affairs.votes.show'))
        ->assertInertia(fn ($page) => $page->has('members', 46)->where('tally.vacant', 0));
});

it('counts the president under the spending brake', function () {
    $this->vote->update(['majority_rule' => MajorityRule::AbsoluteMembers]);

    $this->actingAs($this->editor)
        ->get(voteUrl('workspaces.affairs.votes.show'))
        ->assertInertia(fn ($page) => $page->where('tally.president', null)->where('tally.threshold', 101)->where('tally.headline.open', 200));
});

it('shows the vote to viewers, read-only', function () {
    $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))
        ->get(voteUrl('workspaces.affairs.votes.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.assess', false)->where('can.updateVote', false));

    $this->actingAs($this->editor)
        ->get(voteUrl('workspaces.affairs.votes.show'))
        ->assertInertia(fn ($page) => $page->where('can.updateVote', true));
});

describe('changing assessments', function () {
    beforeEach(function () {
        $this->people = Person::query()->whereHas('councilMemberships', fn ($q) => $q->where('council', 'NR')->activeOn('2026-12-12'))->limit(3)->pluck('id')->all();
    });

    it('saves a click and returns the new state', function () {
        changeStances([['person_id' => $this->people[0], 'stance' => 'yes']])
            ->assertOk()
            ->assertJsonPath('changed.0.person_id', $this->people[0])
            ->assertJsonPath('changed.0.stance', 'yes')
            ->assertJsonStructure(['batch_id']);

        expect(Assessment::query()->where('person_id', $this->people[0])->value('stance'))->toBe(Stance::Yes);
    });

    it('saves a mass change as one batch and undoes it', function () {
        $response = changeStances(array_map(fn ($id) => ['person_id' => $id, 'stance' => 'no', 'source' => 'fraktion'], $this->people))->assertOk();
        $batch = $response->json('batch_id');

        expect(AssessmentEvent::query()->where('batch_id', $batch)->count())->toBe(3);

        $this->postJson(voteUrl('workspaces.affairs.votes.scenarios.assessments.undo', [mainScenario()]), ['batch_id' => $batch])
            ->assertOk()
            ->assertJsonPath('message', __('tally.undone'));
        expect(Assessment::query()->whereIn('person_id', $this->people)->pluck('stance')->unique()->all())->toEqual([Stance::Unknown]);
    });

    it('validates changes', function () {
        changeStances([['person_id' => $this->people[0], 'stance' => 'maybe']])->assertJsonValidationErrors('changes.0.stance');
        changeStances([])->assertJsonValidationErrors('changes');
        changeStances([['person_id' => Person::factory()->create()->id, 'stance' => 'yes']])->assertJsonValidationErrors('changes');
    });

    it('refuses viewers and locked scenarios', function () {
        changeStances([['person_id' => $this->people[0], 'stance' => 'yes']], memberOf($this->workspace, WorkspaceRole::Viewer))->assertForbidden();

        $this->get(voteUrl('workspaces.affairs.votes.show'));
        Scenario::query()->where('vote_id', $this->vote->id)->update(['locked_at' => now()]);
        changeStances([['person_id' => $this->people[0], 'stance' => 'yes']])->assertForbidden();
    });

    it('does not write into another workspace\'s scenario', function () {
        $outsider = memberOf(Workspace::factory()->create(), WorkspaceRole::Owner);

        changeStances([['person_id' => $this->people[0], 'stance' => 'yes']], $outsider)->assertNotFound();
        expect(AssessmentEvent::query()->count())->toBe(0);
    });
});

describe('channels', function () {
    function authChannel(string $channel, User $user): TestResponse
    {
        return test()->actingAs($user)->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
    }

    beforeEach(function () {
        // Tests broadcast to "null"; authorise against a real Reverb driver
        // (test keys, no connection needed) with the app's channels.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
        ]);
        app(BroadcastManager::class)->forgetDrivers();
        require base_path('routes/channels.php');

        $this->actingAs($this->editor)->get(voteUrl('workspaces.affairs.votes.show'));
        $this->scenario = Scenario::query()->where('vote_id', $this->vote->id)->sole();
    });

    it('lets members of the workspace listen to the scenario', function () {
        authChannel("private-scenario.{$this->scenario->id}", memberOf($this->workspace, WorkspaceRole::Viewer))
            ->assertOk()
            ->assertJsonStructure(['auth']);
    });

    it('refuses everybody else', function () {
        $outsider = memberOf(Workspace::factory()->create(), WorkspaceRole::Owner);

        authChannel("private-scenario.{$this->scenario->id}", $outsider)->assertForbidden();
        authChannel("presence-scenario-presence.{$this->scenario->id}", $outsider)->assertForbidden();
        authChannel('private-scenario.00000000-0000-0000-0000-000000000000', $this->editor)->assertForbidden();
    });

    it('refuses ids that are no UUID instead of failing', function () {
        authChannel('private-scenario.999999', $this->editor)->assertForbidden();
        authChannel('presence-scenario-presence.not-a-uuid', $this->editor)->assertForbidden();
    });

    it('tells who is viewing', function () {
        $response = authChannel("presence-scenario-presence.{$this->scenario->id}", $this->editor)->assertOk();

        expect(json_decode($response->json('channel_data'), true)['user_info'])->toBe(['id' => "user:{$this->editor->id}", 'name' => $this->editor->name]);
    });
});
