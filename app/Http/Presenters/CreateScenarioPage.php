<?php

namespace App\Http\Presenters;

use App\Contracts\Actor;
use App\Enums\OfficialDecision;
use App\Enums\Stance;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Guest;
use App\Models\Parliament\OfficialVoting;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Parliament\Roster;
use App\Tally\ScenarioRoster;
use App\Tally\ScenarioSource;

/**
 * Page data of «Neues Szenario»: everything a scenario can start from, with
 * the stances this vote's members would get (D-079).
 */
class CreateScenarioPage
{
    public function __construct(
        private readonly Roster $roster,
        private readonly ScenarioRoster $scenarioRoster,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Affair $affair, Vote $vote, Actor $actor, ?string $from): array
    {
        $this->scenarioRoster->mainScenario($vote, $actor instanceof User ? $actor : null);
        $members = $this->roster->members($vote->council, $vote->roster_date);

        return [
            'affair' => ['id' => $affair->id, 'title' => $affair->title, 'shortNumber' => $affair->short_number],
            'vote' => AffairPresenter::vote($vote),
            'sources' => $this->sources($vote, $actor, array_values($members->pluck('person_id')->all())),
            'from' => $from,
            'memberCount' => $members->count(),
            'parlGroups' => $members
                ->map(fn ($m) => $m->person->parlGroupMemberships->first()?->parlGroup)->filter()
                ->unique('id')->sortBy('abbreviation')
                ->map(fn ($group) => ['id' => $group->id, 'abbreviation' => $group->abbreviation])->values(),
            'stances' => Stance::options(),
        ];
    }

    /**
     * Scenarios and results of the same council: this vote first, then its
     * affair, then the newest. Guests only get their own affair.
     *
     * @param  list<int>  $memberIds
     * @return list<array<string, mixed>>
     */
    private function sources(Vote $vote, Actor $actor, array $memberIds): array
    {
        $votes = Vote::query()
            ->where('council', $vote->council)
            ->whereHas('affair')
            ->when($actor instanceof Guest, fn ($q) => $q->where('affair_id', $vote->affair_id))
            ->with(['affair', 'result.officialVote', 'scenarios' => fn ($q) => $q->orderByDesc('is_main')->orderBy('created_at')])
            ->get()
            ->sortBy([
                fn (Vote $a, Vote $b) => ($b->id === $vote->id) <=> ($a->id === $vote->id),
                fn (Vote $a, Vote $b) => ($b->affair_id === $vote->affair_id) <=> ($a->affair_id === $vote->affair_id),
                fn (Vote $a, Vote $b) => self::time($b) <=> self::time($a),
            ]);

        $expected = [];
        foreach (Assessment::query()->whereIn('scenario_id', $votes->flatMap(fn (Vote $v) => $v->scenarios->pluck('id')))
            ->whereIn('person_id', $memberIds)->selectRaw('scenario_id, stance, count(*) as n')->groupBy('scenario_id', 'stance')->toBase()->get() as $row) {
            $expected[$row->scenario_id][$row->stance] = (int) $row->n;
        }

        $voted = [];
        foreach (OfficialVoting::query()->whereIn('official_vote_id', $votes->pluck('result.official_vote_id')->filter())
            ->whereIn('person_id', $memberIds)->selectRaw('official_vote_id, decision, count(*) as n')->groupBy('official_vote_id', 'decision')->toBase()->get() as $row) {
            $stance = ScenarioSource::fromDecision(OfficialDecision::from($row->decision))->value;
            $voted[$row->official_vote_id][$stance] = ($voted[$row->official_vote_id][$stance] ?? 0) + (int) $row->n;
        }

        $sources = [];
        foreach ($votes as $other) {
            $own = $other->id === $vote->id;
            $about = [
                'scope' => $own ? 'vote' : ($other->affair_id === $vote->affair_id ? 'affair' : 'workspace'),
                'vote' => $other->title,
                'affair' => trim($other->affair->short_number.' '.$other->affair->title),
                'date' => ($other->result->officialVote->voted_at ?? $other->planned_date)?->toIso8601String(),
                // Our position differs: a Ja there probably means a Nein here.
                'swap' => $other->our_position !== $vote->our_position,
            ];

            if ($other->result !== null) {
                $sources[] = ['type' => 'result', 'id' => $other->result->id, 'name' => null, 'isMain' => false, ...$about, 'counts' => $this->counts($voted[$other->result->official_vote_id] ?? [], $memberIds)];
            }

            foreach ($other->scenarios as $scenario) {
                $counts = $expected[$scenario->id] ?? [];
                if (! $own) {
                    unset($counts[Stance::Absent->value]);
                }
                $sources[] = ['type' => 'scenario', 'id' => $scenario->id, 'name' => $scenario->name, 'isMain' => $scenario->is_main, ...$about, 'counts' => $this->counts($counts, $memberIds)];
            }
        }

        return $sources;
    }

    /**
     * Whoever the source doesn't cover is open.
     *
     * @param  array<string, int>  $counts
     * @param  list<int>  $memberIds
     * @return array<string, int>
     */
    private function counts(array $counts, array $memberIds): array
    {
        unset($counts[Stance::Unknown->value]);

        return [...$counts, Stance::Unknown->value => count($memberIds) - array_sum($counts)];
    }

    private static function time(Vote $vote): int
    {
        return ($vote->result->officialVote->voted_at ?? $vote->planned_date ?? $vote->created_at)?->getTimestamp() ?? 0;
    }
}
