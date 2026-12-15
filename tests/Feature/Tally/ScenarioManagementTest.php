<?php

use App\Enums\Council;
use App\Enums\Stance;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Parliament\Canton;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\ParlGroup;
use App\Models\Parliament\ParlGroupMembership;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use App\Tally\ScenarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->owner = memberOf($this->workspace, WorkspaceRole::Owner);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => '2026-12-12']);

    // Four members: two in group S, two in group V.
    $canton = Canton::query()->create(['parl_number' => 1, 'abbreviation' => 'ZH', 'name_de' => 'Zürich']);
    $this->groups = [
        'S' => ParlGroup::query()->create(['parl_number' => 2, 'code' => 'S', 'abbreviation' => 'S', 'name_de' => 'SP', 'active' => true]),
        'V' => ParlGroup::query()->create(['parl_number' => 4, 'code' => 'V', 'abbreviation' => 'V', 'name_de' => 'SVP', 'active' => true]),
    ];
    $this->people = [];
    foreach (['S', 'S', 'V', 'V'] as $group) {
        $membership = CouncilMembership::factory()->create(['council' => Council::NR, 'canton_id' => $canton->id]);
        ParlGroupMembership::query()->create(['parl_id' => (string) Str::uuid(), 'person_id' => $membership->person_id, 'parl_group_id' => $this->groups[$group]->id, 'start_date' => '2023-12-04']);
        $this->people[] = $membership->person_id;
    }

    $this->main = app(ScenarioRoster::class)->mainScenario($this->vote, $this->owner);
});

function scenarioRoute(string $action, ?Scenario $scenario = null): string
{
    $params = [test()->workspace, test()->affair, test()->vote];

    return route("workspaces.affairs.votes.scenarios.{$action}", $scenario ? [...$params, $scenario] : $params);
}

function stanceIn(Scenario $scenario, int $personId): Stance
{
    return Assessment::query()->where('scenario_id', $scenario->id)->where('person_id', $personId)->sole()->stance;
}

function setStance(Scenario $scenario, int $personId, Stance $stance, ?User $by = null): void
{
    app(AssessmentService::class)->apply($scenario, [new AssessmentChange($personId, $stance)], $by ?? test()->editor);
}

it('branches a scenario as an independent copy', function () {
    setStance($this->main, $this->people[0], Stance::Yes);

    $this->actingAs($this->editor)
        ->post(scenarioRoute('store'), ['name' => 'Optimistisch', 'branch_from' => $this->main->id])
        ->assertRedirect();

    $branch = Scenario::query()->where('name', 'Optimistisch')->sole();
    expect($branch->parent_scenario_id)->toBe($this->main->id)
        ->and($branch->is_main)->toBeFalse()
        ->and($branch->assessments()->count())->toBe(4)
        ->and(stanceIn($branch, $this->people[0]))->toBe(Stance::Yes);

    setStance($branch, $this->people[0], Stance::No);
    expect(stanceIn($this->main, $this->people[0]))->toBe(Stance::Yes);
});

it('creates a scenario from parl-group lines', function () {
    $this->actingAs($this->editor)->post(scenarioRoute('store'), [
        'name' => 'Fraktionslinien',
        'group_lines' => [$this->groups['S']->id => 'yes', $this->groups['V']->id => 'no'],
    ])->assertRedirect();

    $scenario = Scenario::query()->where('name', 'Fraktionslinien')->sole();
    expect(stanceIn($scenario, $this->people[0]))->toBe(Stance::Yes)
        ->and(stanceIn($scenario, $this->people[3]))->toBe(Stance::No)
        ->and($scenario->assessments()->where('source', 'fraktion')->count())->toBe(4);
});

it('makes another scenario the main one, keeping exactly one', function () {
    $other = app(ScenarioService::class)->create($this->vote, 'B', $this->editor);

    $this->actingAs($this->editor)->post(scenarioRoute('main', $other))->assertRedirect();

    expect($other->refresh()->is_main)->toBeTrue()
        ->and($this->main->refresh()->is_main)->toBeFalse()
        ->and(Scenario::query()->where('vote_id', $this->vote->id)->where('is_main', true)->count())->toBe(1);

    // The vote page now opens the new main scenario.
    $this->get(route('workspaces.affairs.votes.show', [$this->workspace, $this->affair, $this->vote]))
        ->assertInertia(fn ($page) => $page->where('scenario.id', $other->id)->has('scenarios', 2));
});

it('never deletes the main scenario', function () {
    $other = app(ScenarioService::class)->create($this->vote, 'B', $this->editor);
    $this->actingAs($this->editor);

    $this->delete(scenarioRoute('destroy', $this->main))->assertForbidden();
    $this->delete(scenarioRoute('destroy', $other))->assertRedirect();

    expect(Scenario::query()->where('vote_id', $this->vote->id)->count())->toBe(1)
        ->and(Scenario::withTrashed()->find($other->id)?->trashed())->toBeTrue();
});

describe('lock and unlock (Phase 7 acceptance)', function () {
    it('makes a locked scenario read-only', function () {
        $this->actingAs($this->editor)->post(scenarioRoute('lock', $this->main))->assertRedirect();

        expect($this->main->refresh()->isLocked())->toBeTrue()
            ->and($this->main->actorIs('locked_by', $this->editor))->toBeTrue()
            ->and(Activity::query()->where('event', 'scenario.locked')->exists())->toBeTrue();

        $this->postJson(scenarioRoute('assessments.update', $this->main), ['changes' => [['person_id' => $this->people[0], 'stance' => 'yes']]])->assertForbidden();
        $this->patch(scenarioRoute('update', $this->main), ['name' => 'Neu'])->assertForbidden();
    });

    it('lets the person who locked it unlock it', function () {
        $this->actingAs($this->editor)->post(scenarioRoute('lock', $this->main));
        $this->post(scenarioRoute('unlock', $this->main))->assertRedirect();

        expect($this->main->refresh()->isLocked())->toBeFalse();
    });

    it('lets owners but not other editors unlock it', function () {
        $this->actingAs($this->editor)->post(scenarioRoute('lock', $this->main));

        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Editor))->post(scenarioRoute('unlock', $this->main))->assertForbidden();
        expect($this->main->refresh()->isLocked())->toBeTrue();

        $this->actingAs($this->owner)->post(scenarioRoute('unlock', $this->main))->assertRedirect();
        expect($this->main->refresh()->isLocked())->toBeFalse();
    });

    it('does not let viewers lock', function () {
        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))->post(scenarioRoute('lock', $this->main))->assertForbidden();
    });

    it('cannot delete a locked scenario', function () {
        $other = app(ScenarioService::class)->create($this->vote, 'B', $this->editor);
        $this->actingAs($this->editor)->post(scenarioRoute('lock', $other));

        $this->delete(scenarioRoute('destroy', $other))->assertForbidden();
    });
});

describe('verification (Phase 7 acceptance)', function () {
    function verification(): ?array
    {
        $state = null;
        test()->get(route('workspaces.affairs.votes.show', [test()->workspace, test()->affair, test()->vote]))
            ->assertInertia(function ($page) use (&$state) {
                $state = $page->toArray()['props']['scenario']['verification'];
            });

        return $state;
    }

    it('records who verified the scenario', function () {
        $this->actingAs($this->editor)->post(scenarioRoute('verify', $this->main), ['comment' => 'Mit Fraktionen abgeglichen'])->assertRedirect();

        expect(verification())->toMatchArray(['by' => $this->editor->name, 'comment' => 'Mit Fraktionen abgeglichen', 'outdated' => false]);
    });

    it('becomes outdated («veraltet») after a change', function () {
        $this->actingAs($this->editor)->post(scenarioRoute('verify', $this->main));

        setStance($this->main, $this->people[0], Stance::Yes);

        expect(verification()['outdated'])->toBeTrue();
    });

    it('is current again after changing back, and ignores notes', function () {
        $this->actingAs($this->editor)->post(scenarioRoute('verify', $this->main));

        setStance($this->main, $this->people[0], Stance::Yes);
        setStance($this->main, $this->people[0], Stance::Unknown);
        app(AssessmentService::class)->apply($this->main, [new AssessmentChange($this->people[1], note: 'Nur eine Notiz')], $this->editor);

        expect(verification()['outdated'])->toBeFalse();
    });
});

describe('list of scenarios', function () {
    it('shows every scenario with its count, last change and actions', function () {
        $other = app(ScenarioService::class)->create($this->vote, 'B', $this->editor, branchFrom: $this->main, description: ' Annahme: alles gut ');
        setStance($other, $this->people[1], Stance::No);
        setStance($other, $this->people[2], Stance::LeanYes, $this->owner);
        app(ScenarioService::class)->lock($other, $this->owner);

        $this->actingAs($this->editor)->get(scenarioRoute('index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('votes/Scenarios')
                ->has('scenarios', 2)
                ->where('scenarios.0.isMain', true)
                ->where('scenarios.0.changedAt', null)
                ->where('scenarios.0.open', 4)
                ->where('scenarios.0.can.delete', false)
                ->where('scenarios.1.description', 'Annahme: alles gut')
                ->where('scenarios.1.expected.yes', 1)
                ->where('scenarios.1.expected.no', 1)
                ->where('scenarios.1.open', 2)
                ->where('scenarios.1.changedBy', $this->owner->name)
                ->where('scenarios.1.locked', true)
                ->where('scenarios.1.can.update', false)
                // Only the person who locked it, or an owner.
                ->where('scenarios.1.can.unlock', false)
                ->where('canCreate', true)
                ->has('differences', 0));
    });

    it('compares any scenarios, also without the main one', function () {
        $service = app(ScenarioService::class);
        [$b, $c] = [$service->create($this->vote, 'B', $this->editor), $service->create($this->vote, 'C', $this->editor)];
        setStance($b, $this->people[1], Stance::No);
        setStance($c, $this->people[2], Stance::Yes);
        // Only differs from the main scenario, which is not compared.
        setStance($b, $this->people[3], Stance::Yes);
        setStance($c, $this->people[3], Stance::Yes);

        $this->actingAs($this->editor)->get(scenarioRoute('index').'?compare[]='.$c->id.'&compare[]='.$b->id)->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('compare', [$b->id, $c->id])
                ->where('differences', fn ($rows) => collect($rows)->pluck('stances', 'personId')->sortKeys()->all() === collect([
                    $this->people[1] => ['no', 'unknown'],
                    $this->people[2] => ['unknown', 'yes'],
                ])->sortKeys()->all()));
    });

    it('ignores scenarios of other votes and nonsense in the URL', function () {
        $foreign = app(ScenarioRoster::class)->mainScenario(Vote::factory()->for_($this->affair)->create());

        $this->actingAs($this->editor)->get(scenarioRoute('index').'?compare[]='.$foreign->id.'&compare[]='.$this->main->id.'&compare[]=x&compare[a][]=y')
            ->assertOk()->assertInertia(fn ($page) => $page->where('compare', [$this->main->id])->has('differences', 0));
        $this->get(scenarioRoute('index').'?compare=x')->assertOk();
    });

    it('is open to viewers, without actions', function () {
        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))->get(scenarioRoute('index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('canCreate', false)
                ->where('scenarios.0.can', ['update' => false, 'setMain' => false, 'lock' => false, 'unlock' => false, 'verify' => false, 'delete' => false]));
    });
});

it('changes name and description, and records it once', function () {
    $this->actingAs($this->editor);
    $save = fn (array $data) => $this->patch(scenarioRoute('update', $this->main), $data);

    $save(['name' => 'Basis', 'description' => 'Annahme: Stimmfreigabe'])->assertSessionHasNoErrors();
    $save(['name' => 'Basis', 'description' => 'Annahme: Stimmfreigabe'])->assertSessionHasNoErrors();
    $save(['name' => 'Basis', 'description' => str_repeat('x', 501)])->assertSessionHasErrors('description');
    expect($this->main->refresh()->only('name', 'description'))->toBe(['name' => 'Basis', 'description' => 'Annahme: Stimmfreigabe'])
        ->and(Activity::query()->where('event', 'scenario.renamed')->count())->toBe(1);

    $save(['name' => 'Basis', 'description' => ''])->assertSessionHasNoErrors();
    expect($this->main->refresh()->description)->toBeNull()
        ->and(Activity::query()->where('event', 'scenario.described')->count())->toBe(1);
});

it('returns to the list after deleting there', function () {
    $other = app(ScenarioService::class)->create($this->vote, 'B', $this->editor);

    $this->actingAs($this->editor)->delete(scenarioRoute('destroy', $other), ['list' => true])->assertRedirect(scenarioRoute('index'));
});

it('shows the history of a member', function () {
    setStance($this->main, $this->people[0], Stance::Yes);
    setStance($this->main, $this->people[0], Stance::LeanNo, $this->owner);

    $this->actingAs($this->editor)
        ->getJson(scenarioRoute('history', $this->main).'?person='.$this->people[0])
        ->assertOk()
        ->assertJsonCount(2, 'events')
        ->assertJsonPath('events.0.old', 'yes')
        ->assertJsonPath('events.0.new', 'lean_no')
        ->assertJsonPath('events.0.by', $this->owner->name);
});
