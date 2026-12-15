<?php

use App\Enums\AssessmentSource;
use App\Enums\Confidence;
use App\Enums\Council;
use App\Enums\Stance;
use App\Enums\WorkspaceRole;
use App\Events\AssessmentsChanged;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Parliament\Canton;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioLockedException;
use App\Tally\ScenarioRoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/**
 * A small NR: $count members from 2023-12-04 on.
 *
 * @return list<Person>
 */
function council(int $count, Council $council = Council::NR, string $start = '2023-12-04', ?string $end = null): array
{
    $canton = Canton::query()->firstOrCreate(['abbreviation' => 'ZH'], ['parl_number' => 1, 'name_de' => 'Zürich']);

    return array_map(function () use ($council, $canton, $start, $end) {
        $membership = CouncilMembership::factory()->create([
            'council' => $council, 'canton_id' => $canton->id, 'start_date' => $start, 'end_date' => $end,
        ]);

        return $membership->person;
    }, range(1, $count));
}

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => '2026-12-12']);
    $this->people = council(5);
    $this->scenario = app(ScenarioRoster::class)->mainScenario($this->vote, $this->editor);
    $this->service = app(AssessmentService::class);
});

function stanceOf(Person $person): Stance
{
    return Assessment::query()->where('scenario_id', test()->scenario->id)->where('person_id', $person->id)->sole()->stance;
}

it('creates the main scenario with one unknown row per roster member', function () {
    expect($this->scenario->is_main)->toBeTrue()
        ->and($this->scenario->name)->toBe('Hauptszenario')
        ->and($this->scenario->assessments()->count())->toBe(5)
        ->and($this->scenario->assessments()->where('stance', 'unknown')->count())->toBe(5);

    // Idempotent.
    expect(app(ScenarioRoster::class)->mainScenario($this->vote)->id)->toBe($this->scenario->id)
        ->and($this->scenario->assessments()->count())->toBe(5);
});

it('follows the roster day: leavers are flagged, newcomers added', function () {
    $leaver = $this->people[0];
    CouncilMembership::query()->where('person_id', $leaver->id)->update(['end_date' => '2026-12-31']);
    [$newcomer] = council(1, start: '2027-01-01');

    $this->vote->update(['roster_date' => '2027-01-15']);
    $result = app(ScenarioRoster::class)->sync($this->scenario->refresh(), $this->vote->refresh());

    expect($result)->toBe(['added' => 1, 'off_roster' => 1, 'back_on_roster' => 0])
        ->and(Assessment::query()->where('person_id', $leaver->id)->value('off_roster'))->toBeTrue()
        ->and(Assessment::query()->where('person_id', $newcomer->id)->exists())->toBeTrue();
});

it('writes changes with history and actor', function () {
    Event::fake([AssessmentsChanged::class]);
    $person = $this->people[0];

    $result = $this->service->apply($this->scenario, [
        new AssessmentChange($person->id, Stance::LeanYes, Confidence::Medium, AssessmentSource::DirectContact, '  Gespräch in der Wandelhalle  '),
    ], $this->editor);

    $assessment = Assessment::query()->where('person_id', $person->id)->sole();
    expect($assessment->stance)->toBe(Stance::LeanYes)
        ->and($assessment->note)->toBe('Gespräch in der Wandelhalle')
        ->and($assessment->actorIs('updated_by', $this->editor))->toBeTrue()
        ->and($result['changed'])->toHaveCount(1);

    $event = AssessmentEvent::query()->sole();
    expect($event->only('old_stance', 'new_stance', 'new_confidence', 'new_source', 'batch_id'))->toBe([
        'old_stance' => 'unknown', 'new_stance' => 'lean_yes', 'new_confidence' => 'medium',
        'new_source' => 'direct_contact', 'batch_id' => $result['batch_id'],
    ])->and($event->actorIs('actor', $this->editor))->toBeTrue();

    Event::assertDispatched(AssessmentsChanged::class, fn (AssessmentsChanged $e) => $e->scenarioId === $this->scenario->id
        && $e->batchId === $result['batch_id']
        && collect($e->broadcastOn())->pluck('name')->all() === ["private-scenario.{$this->scenario->id}"]);
});

it('keeps fields that are not part of the change', function () {
    $person = $this->people[0];
    $this->service->apply($this->scenario, [new AssessmentChange($person->id, Stance::Yes, Confidence::High, AssessmentSource::Fraktion, 'Notiz')], $this->editor);

    $this->service->apply($this->scenario, [new AssessmentChange($person->id, Stance::No)], $this->editor);

    $assessment = Assessment::query()->where('person_id', $person->id)->sole();
    expect($assessment->stance)->toBe(Stance::No)
        ->and($assessment->confidence)->toBe(Confidence::High)
        ->and($assessment->note)->toBe('Notiz');
});

it('writes nothing when nothing changes', function () {
    Event::fake([AssessmentsChanged::class]);

    $result = $this->service->apply($this->scenario, [new AssessmentChange($this->people[0]->id, Stance::Unknown)], $this->editor);

    expect($result['changed'])->toBe([])->and(AssessmentEvent::query()->count())->toBe(0);
    Event::assertNotDispatched(AssessmentsChanged::class);
});

it('applies a mass change as one batch and undoes it', function () {
    $ids = array_map(fn ($p) => $p->id, $this->people);
    $first = $this->service->apply($this->scenario, [new AssessmentChange($ids[0], Stance::No)], $this->editor);

    $batch = $this->service->apply($this->scenario, array_map(fn ($id) => new AssessmentChange($id, Stance::Yes), $ids), $this->editor);
    expect(AssessmentEvent::query()->where('batch_id', $batch['batch_id'])->count())->toBe(5);

    $undo = $this->service->undo($this->scenario, $batch['batch_id'], $this->editor);

    expect(stanceOf($this->people[0]))->toBe(Stance::No)
        ->and(stanceOf($this->people[1]))->toBe(Stance::Unknown)
        ->and($undo['skipped'])->toBe([])
        ->and(AssessmentEvent::query()->where('undo_of_batch_id', $batch['batch_id'])->count())->toBe(5);

    // An undone batch can't be undone again.
    expect(fn () => $this->service->undo($this->scenario, $batch['batch_id'], $this->editor))->toThrow(ValidationException::class);
    expect($first)->toHaveKey('batch_id');
});

it('does not undo members changed by someone else since', function () {
    $other = memberOf($this->workspace, WorkspaceRole::Editor);
    $batch = $this->service->apply($this->scenario, [
        new AssessmentChange($this->people[0]->id, Stance::Yes),
        new AssessmentChange($this->people[1]->id, Stance::Yes),
    ], $this->editor);
    $this->service->apply($this->scenario, [new AssessmentChange($this->people[1]->id, Stance::No)], $other);

    $undo = $this->service->undo($this->scenario, $batch['batch_id'], $this->editor);

    expect(stanceOf($this->people[0]))->toBe(Stance::Unknown)
        ->and(stanceOf($this->people[1]))->toBe(Stance::No)
        ->and($undo['skipped'])->toBe([$this->people[1]->id]);
});

it('refuses members outside the scenario and locked scenarios', function () {
    $stranger = Person::factory()->create();

    expect(fn () => $this->service->apply($this->scenario, [new AssessmentChange($stranger->id, Stance::Yes)], $this->editor))
        ->toThrow(ValidationException::class);

    $this->scenario->forceFill(['locked_at' => now()])->save();
    expect(fn () => $this->service->apply($this->scenario, [new AssessmentChange($this->people[0]->id, Stance::Yes)], $this->editor))
        ->toThrow(ScenarioLockedException::class);
});

it('broadcasts large batches in several messages within Reverb\'s size limit', function () {
    Event::fake([AssessmentsChanged::class]);
    $many = council(150);
    app(ScenarioRoster::class)->sync($this->scenario->refresh(), $this->vote);

    $this->service->apply($this->scenario, array_map(
        fn ($p) => new AssessmentChange($p->id, Stance::Yes, Confidence::High, AssessmentSource::Fraktion, str_repeat('Notiz ', 20)),
        $many,
    ), $this->editor);

    $events = Event::dispatched(AssessmentsChanged::class)->map(fn ($e) => $e[0]);
    expect($events->count())->toBeGreaterThan(1)
        ->and($events->sum(fn ($e) => count($e->assessments)))->toBe(150)
        ->and($events->every(fn ($e) => strlen(json_encode($e->assessments)) < 10_000))->toBeTrue();
});

it('saves even if the broadcast fails', function () {
    Event::listen(AssessmentsChanged::class, fn () => throw new RuntimeException('Reverb down'));

    $result = $this->service->apply($this->scenario, [new AssessmentChange($this->people[0]->id, Stance::Yes)], $this->editor);

    expect($result['changed'])->toHaveCount(1)->and(stanceOf($this->people[0]))->toBe(Stance::Yes);
});
