<?php

namespace App\Tally;

use App\Enums\Stance;
use App\Models\Assessment;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Parliament\Roster;
use Illuminate\Support\Facades\DB;

/**
 * Keeps scenarios in line with the vote's roster (PLAN.md §3.2): one row per
 * member of the council on the roster day. Members who left keep their row,
 * flagged off_roster and not counted; new members start as "unknown".
 */
class ScenarioRoster
{
    public function __construct(private readonly Roster $roster) {}

    /**
     * The vote's main scenario, created on first use.
     */
    public function mainScenario(Vote $vote, ?User $by = null): Scenario
    {
        $scenario = $vote->mainScenario()->first();

        if ($scenario === null) {
            $scenario = DB::transaction(function () use ($vote, $by) {
                $scenario = new Scenario(['name' => __('tally.main_scenario'), 'is_main' => true]);
                $scenario->workspace_id = $vote->workspace_id;
                $scenario->vote_id = $vote->id;
                $scenario->created_by = $by?->id;
                $scenario->save();

                return $scenario;
            });
        }

        $this->sync($scenario, $vote);

        return $scenario;
    }

    /**
     * @return array{added: int, off_roster: int, back_on_roster: int}
     */
    public function sync(Scenario $scenario, ?Vote $vote = null): array
    {
        $vote ??= $scenario->vote;

        // Frozen with the official result (D-076); only a new scenario is still filled.
        if ($vote->official_vote_id !== null && $scenario->assessments()->exists()) {
            return ['added' => 0, 'off_roster' => 0, 'back_on_roster' => 0];
        }

        $members = $this->roster->members($vote->council, $vote->roster_date)->pluck('person_id')->all();
        $memberSet = array_flip($members);

        return DB::transaction(function () use ($scenario, $members, $memberSet) {
            $existing = Assessment::query()->where('scenario_id', $scenario->id)->pluck('off_roster', 'person_id');
            $now = now();

            $missing = array_values(array_filter($members, fn (int $id) => ! $existing->has($id)));
            $rows = array_map(fn (int $personId) => [
                'workspace_id' => $scenario->workspace_id,
                'scenario_id' => $scenario->id,
                'person_id' => $personId,
                'stance' => Stance::Unknown->value,
                'off_roster' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ], $missing);

            foreach (array_chunk($rows, 500) as $chunk) {
                Assessment::query()->insert($chunk);
            }

            $leave = $existing->filter(fn ($off, $personId) => ! $off && ! isset($memberSet[$personId]))->keys();
            $return = $existing->filter(fn ($off, $personId) => $off && isset($memberSet[$personId]))->keys();

            Assessment::query()->where('scenario_id', $scenario->id)->whereIn('person_id', $leave)->update(['off_roster' => true]);
            Assessment::query()->where('scenario_id', $scenario->id)->whereIn('person_id', $return)->update(['off_roster' => false]);

            return ['added' => count($rows), 'off_roster' => $leave->count(), 'back_on_roster' => $return->count()];
        });
    }
}
