<?php

namespace App\Tally;

use App\Enums\Stance;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Scenario;

/**
 * How a member was assessed on the workspace's other affairs (PLAN.md §7.1),
 * from the main scenarios. With an affair: only affairs sharing a label or
 * an official topic with it. Votes with an official result also say how the
 * member really voted (D-057, D-077). Shown as a hint, never applied automatically.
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

        // Never from Kommission content, not even for Kreis members (rule 2, D-103).
        $rows = Assessment::query()->outsideCommittees()
            ->where('assessments.workspace_id', $workspaceId)
            ->where('person_id', $person->id)
            ->where('off_roster', false)
            // Open ones only if the official result says how they voted.
            ->where(fn ($q) => $q->where('stance', '!=', Stance::Unknown->value)
                ->orWhereHas('scenario.vote', fn ($q) => $q->whereNotNull('result_id')))
            ->whereHas('scenario', fn ($q) => $q->where('is_main', true))
            ->whereHas('scenario.vote.affair')
            ->with([
                'scenario.vote.affair.labels', 'scenario.vote.affair.topics',
                'scenario.vote.result.officialVote.votings' => fn ($q) => $q->where('person_id', $person->id),
            ])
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

            $decision = $vote->result?->officialVote->votings->first()?->decision;

            if ($assessment->stance === Stance::Unknown && $decision === null) {
                continue;
            }

            $hints[] = [
                'affair' => ['id' => $other->id, 'title' => $other->title, 'shortNumber' => $other->short_number],
                'vote' => ['id' => $vote->id, 'title' => $vote->title, 'council' => $vote->council->value, 'plannedDate' => $vote->planned_date?->toDateString()],
                'stance' => $assessment->stance->value,
                'forUs' => $forUs,
                'shared' => $shared,
                'decision' => $decision?->value,
                'match' => $decision === null ? null : ResultComparison::match($assessment->stance, $decision),
            ];
        }

        usort($hints, fn ($a, $b) => strcmp((string) $b['vote']['plannedDate'], (string) $a['vote']['plannedDate']));

        return $hints;
    }

    /**
     * How the member voted in the workspace's official results that no
     * Entscheid is linked to (yet). There was no expectation, so they never
     * count towards the Trefferquote (D-105).
     *
     * @return list<array{id: string, title: string, council: string, votedAt: string|null, affair: array{id: string, title: string, shortNumber: string|null}, decision: string}>
     */
    public function unlinkedResults(Person $person, string $workspaceId): array
    {
        $results = Result::query()
            ->where('results.workspace_id', $workspaceId)
            ->whereDoesntHave('votes')
            ->whereHas('affair')
            ->whereHas('officialVote.votings', fn ($q) => $q->where('person_id', $person->id))
            ->with([
                'affair:id,title,short_number',
                'officialVote.votings' => fn ($q) => $q->where('person_id', $person->id),
            ])
            ->get();

        return array_values($results
            ->sortByDesc(fn (Result $result) => $result->officialVote->voted_at?->toIso8601String() ?? '')
            ->map(fn (Result $result) => [
                'id' => $result->id,
                'title' => $result->title,
                'council' => $result->officialVote->council->value,
                'votedAt' => $result->officialVote->voted_at?->toDateString(),
                'affair' => ['id' => $result->affair->id, 'title' => $result->affair->title, 'shortNumber' => $result->affair->short_number],
                'decision' => $result->officialVote->votings->firstOrFail()->decision->value,
            ])
            ->all());
    }
}
