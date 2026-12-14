<?php

namespace App\Tally;

use App\Enums\Stance;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Parliament\Person;
use App\Models\Scenario;

/**
 * How a member was assessed on the workspace's other affairs (PLAN.md §7.1),
 * from the main scenarios. With an affair: only affairs sharing a label or
 * an official topic with it. Shown as a hint, never applied automatically.
 */
class PersonHints
{
    /**
     * @return list<array<string, mixed>>
     */
    public function for(Person $person, string $workspaceId, ?Affair $affair = null): array
    {
        $labelIds = $affair?->labels()->pluck('labels.id')->all() ?? [];
        $topicIds = $affair?->topics()->pluck('topics.id')->all() ?? [];

        if ($affair !== null && $labelIds === [] && $topicIds === []) {
            return [];
        }

        $rows = Assessment::query()
            ->where('assessments.workspace_id', $workspaceId)
            ->where('person_id', $person->id)
            ->where('off_roster', false)
            ->where('stance', '!=', Stance::Unknown->value)
            ->whereHas('scenario', fn ($q) => $q->where('is_main', true))
            ->with(['scenario.vote.affair.labels', 'scenario.vote.affair.topics'])
            ->get();

        $hints = [];

        foreach ($rows as $assessment) {
            /** @var Scenario $scenario */
            $scenario = $assessment->scenario;
            $vote = $scenario->vote;
            $other = $vote->affair;

            if ($affair !== null && $other->id === $affair->id) {
                continue;
            }

            $shared = [
                ...$other->labels->whereIn('id', $labelIds)->pluck('name')->all(),
                ...$other->topics->whereIn('id', $topicIds)->pluck('name_de')->all(),
            ];

            if ($affair !== null && $shared === []) {
                continue;
            }

            $usYes = $vote->our_position->value === 'yes';
            $forUs = match ($assessment->stance) {
                Stance::Yes, Stance::LeanYes => $usYes,
                Stance::No, Stance::LeanNo => ! $usYes,
                default => null,
            };

            $hints[] = [
                'affair' => ['id' => $other->id, 'title' => $other->title, 'shortNumber' => $other->short_number],
                'vote' => ['id' => $vote->id, 'title' => $vote->title, 'council' => $vote->council->value, 'plannedDate' => $vote->planned_date?->toDateString()],
                'stance' => $assessment->stance->value,
                'forUs' => $forUs,
                'shared' => $shared,
            ];
        }

        usort($hints, fn ($a, $b) => strcmp((string) $b['vote']['plannedDate'], (string) $a['vote']['plannedDate']));

        return $hints;
    }
}
