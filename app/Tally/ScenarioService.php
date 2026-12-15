<?php

namespace App\Tally;

use App\Contracts\Actor;
use App\Enums\Stance;
use App\Models\Assessment;
use App\Models\Guest;
use App\Models\Scenario;
use App\Models\ScenarioVerification;
use App\Models\User;
use App\Models\Vote;
use App\Parliament\Roster;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Scenario management (PLAN.md §6.4): create (empty, from parl-group lines,
 * branch), rename, set main, lock/unlock, verify, compare, delete.
 * Assessments themselves are only changed through AssessmentService.
 */
class ScenarioService
{
    public function __construct(
        private readonly ScenarioRoster $roster,
        private readonly AssessmentService $assessments,
    ) {}

    /**
     * @param  array<int|string, string>  $groupLines  parl group id => stance, for «aus Fraktionslinien»
     * @param  ScenarioSource|null  $source  stances from another vote
     */
    public function create(Vote $vote, string $name, Actor $by, ?Scenario $branchFrom = null, array $groupLines = [], ?ScenarioSource $source = null): Scenario
    {
        return DB::transaction(function () use ($vote, $name, $by, $branchFrom, $groupLines, $source) {
            // Linking the official result freezes the vote (OfficialResultService).
            if (Vote::query()->whereKey($vote->id)->lockForUpdate()->firstOrFail()->official_vote_id !== null) {
                throw ValidationException::withMessages(['name' => __('results.frozen')]);
            }

            $scenario = new Scenario(['name' => trim($name), 'is_main' => false]);
            $scenario->workspace_id = $vote->workspace_id;
            $scenario->vote_id = $vote->id;
            $scenario->created_by = $by instanceof User ? $by->id : null;
            $scenario->created_by_guest_id = $by instanceof Guest ? $by->id : null;
            $scenario->parent_scenario_id = $branchFrom?->id;
            $scenario->save();

            if ($branchFrom !== null) {
                // Branch: copy all rows (PLAN.md §3.3). History starts with the branch.
                DB::statement(
                    'INSERT INTO assessments (workspace_id, scenario_id, person_id, stance, confidence, source, note, off_roster, updated_by_type, updated_by_id, created_at, updated_at)
                     SELECT workspace_id, ?, person_id, stance, confidence, source, note, off_roster, updated_by_type, updated_by_id, now(), now()
                     FROM assessments WHERE scenario_id = ?',
                    [$scenario->id, $branchFrom->id],
                );
            }

            $this->roster->sync($scenario, $vote);

            if ($groupLines !== []) {
                $this->applyGroupLines($scenario, $vote, $groupLines, $by);
            }

            if ($source !== null) {
                $this->applySource($scenario, $source, $by);
            }

            Audit::log('scenario.created', $scenario, ['vote_id' => $vote->id, 'branch_of' => $branchFrom?->id, 'name' => $scenario->name, ...($source?->auditProperties() ?? [])], $this->model($by));

            return $scenario;
        });
    }

    /**
     * Only stances are taken over, for members of this vote's roster. Notes,
     * confidence and source belong to the other vote.
     */
    private function applySource(Scenario $scenario, ScenarioSource $source, Actor $by): void
    {
        $members = $scenario->assessments()->where('off_roster', false)->pluck('person_id')->flip();
        $from = $source->assessmentSource();

        $changes = $source->stances()->intersectByKeys($members)
            ->map(fn (Stance $stance, int $personId) => new AssessmentChange($personId, $stance, source: $from));

        $this->assessments->apply($scenario, array_values($changes->all()), $by);
    }

    /**
     * @param  array<int|string, string>  $groupLines
     */
    private function applyGroupLines(Scenario $scenario, Vote $vote, array $groupLines, Actor $by): void
    {
        $members = app(Roster::class)->members($vote->council, $vote->roster_date);
        $changes = [];

        foreach ($members as $membership) {
            $group = $membership->person->parlGroupMemberships->first()?->parl_group_id;

            if ($group !== null && isset($groupLines[$group]) && $groupLines[$group] !== '') {
                $changes[] = new AssessmentChange($membership->person_id, Stance::from($groupLines[$group]), source: 'fraktion');
            }
        }

        $this->assessments->apply($scenario, $changes, $by);
    }

    public function rename(Scenario $scenario, string $name, Actor $by): void
    {
        $old = $scenario->name;
        $scenario->update(['name' => trim($name)]);
        Audit::log('scenario.renamed', $scenario, ['old' => $old, 'new' => $scenario->name], $this->model($by));
    }

    public function setMain(Scenario $scenario, Actor $by): void
    {
        DB::transaction(function () use ($scenario) {
            Scenario::query()->where('vote_id', $scenario->vote_id)->where('is_main', true)->update(['is_main' => false]);
            $scenario->forceFill(['is_main' => true])->save();
        });

        Audit::log('scenario.set_main', $scenario, ['vote_id' => $scenario->vote_id], $this->model($by));
    }

    public function lock(Scenario $scenario, Actor $by): void
    {
        $scenario->setActor('locked_by', $by);
        $scenario->locked_at = now();
        $scenario->save();

        Audit::log('scenario.locked', $scenario, [], $this->model($by));
    }

    public function unlock(Scenario $scenario, Actor $by): void
    {
        $scenario->setActor('locked_by', null);
        $scenario->locked_at = null;
        $scenario->save();

        Audit::log('scenario.unlocked', $scenario, [], $this->model($by));
    }

    public function delete(Scenario $scenario, Actor $by): void
    {
        if ($scenario->is_main) {
            throw ValidationException::withMessages(['scenario' => __('scenarios.cannot_delete_main')]);
        }

        $scenario->delete();
        Audit::log('scenario.deleted', $scenario, ['name' => $scenario->name], $this->model($by));
    }

    public function verify(Scenario $scenario, ?string $comment, Actor $by): ScenarioVerification
    {
        $verification = new ScenarioVerification([
            'scenario_id' => $scenario->id,
            'comment' => $comment === null || trim($comment) === '' ? null : trim($comment),
            'state_hash' => $this->stateHash($scenario),
            'verified_at' => now(),
        ]);
        $verification->workspace_id = $scenario->workspace_id;
        $verification->setActor('verified_by', $by);
        $verification->save();

        Audit::log('scenario.verified', $scenario, ['state_hash' => $verification->state_hash], $this->model($by));

        return $verification;
    }

    /**
     * Fingerprint of the counted state: stance, confidence and source of
     * every member on the roster, sorted. Notes don't count (D-053).
     */
    public function stateHash(Scenario $scenario): string
    {
        $rows = Assessment::query()
            ->where('scenario_id', $scenario->id)
            ->where('off_roster', false)
            ->orderBy('person_id')
            ->get(['person_id', 'stance', 'confidence', 'source'])
            ->map(fn (Assessment $a) => implode(':', [$a->person_id, $a->stance->value, $a->confidence->value ?? '', $a->source->value ?? '']))
            ->implode("\n");

        return hash('sha256', $rows);
    }

    /**
     * Latest verification and whether it still matches the scenario.
     *
     * @return array{by: string|null, at: string, comment: string|null, outdated: bool}|null
     */
    public function verificationState(Scenario $scenario): ?array
    {
        $latest = $scenario->verifications()->with('verifiedBy')->first();

        if ($latest === null) {
            return null;
        }

        /** @var Actor|null $by */
        $by = $latest->verifiedBy;

        return [
            'by' => $by?->actorName(),
            'at' => $latest->verified_at->toIso8601String(),
            'comment' => $latest->comment,
            'outdated' => $latest->state_hash !== $this->stateHash($scenario),
        ];
    }

    /**
     * Members whose stance differs between two scenarios of the same vote.
     *
     * @return list<array{person_id: int, a: string, b: string}>
     */
    public function compare(Scenario $a, Scenario $b): array
    {
        $stancesB = Assessment::query()->where('scenario_id', $b->id)->pluck('stance', 'person_id');

        $diff = [];
        foreach (Assessment::query()->where('scenario_id', $a->id)->orderBy('person_id')->get(['person_id', 'stance']) as $row) {
            $other = $stancesB[$row->person_id] ?? null;

            if ($other !== null && $other !== $row->stance) {
                $diff[] = ['person_id' => $row->person_id, 'a' => $row->stance->value, 'b' => $other->value];
            }
        }

        return $diff;
    }

    private function model(Actor $actor): ?Model
    {
        return $actor instanceof Model ? $actor : null;
    }
}
