<?php

namespace App\Tally;

use App\Contracts\Actor;
use App\Enums\OfficialDecision;
use App\Enums\Stance;
use App\Models\Assessment;
use App\Models\Guest;
use App\Models\Parliament\OfficialVoting;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\Vote;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What a new scenario can start from: scenarios and official results of the
 * same council, in one list (D-079, D-084). This vote first, then its affair,
 * then the newest. Guests only get their own affair.
 *
 * Searched in the database and counted only for what is returned, so it
 * doesn't get slower with every vote of the workspace.
 */
class ScenarioSourceSearch
{
    public const int LIMIT = 20;

    /**
     * @param  list<int>  $memberIds  members on the vote's roster day
     * @param  string|null  $include  a scenario that has to be in the list
     * @return array{sources: list<array<string, mixed>>, more: bool}
     */
    public function search(Vote $vote, Actor $actor, array $memberIds, string $search = '', ?string $include = null): array
    {
        $words = array_slice(preg_split('#[\s/]+#u', mb_strtolower($search), flags: PREG_SPLIT_NO_EMPTY) ?: [], 0, 8);

        $scenarios = $this->scenarios($vote, $actor, $words)->limit(self::LIMIT + 1)->get();
        $results = $this->results($vote, $actor, $words)->limit(self::LIMIT + 1)->get();

        $found = $this->merge($vote, $scenarios, $results);
        $more = $found->count() > self::LIMIT;
        $found = $found->take(self::LIMIT);

        if ($include !== null && ! $found->contains(fn (Scenario|Result $s) => $s->getKey() === $include)) {
            $extra = $this->scenarios($vote, $actor, [])->whereKey($include)->first();
            $found = $extra === null ? $found : $found->prepend($extra);
        }

        return ['sources' => $this->present($vote, $found, $memberIds), 'more' => $more];
    }

    /**
     * @param  list<string>  $words
     * @return Builder<Scenario>
     */
    private function scenarios(Vote $vote, Actor $actor, array $words): Builder
    {
        $query = Scenario::query()
            ->select('scenarios.*')
            ->join('votes', 'votes.id', '=', 'scenarios.vote_id')
            ->leftJoin('results', 'results.id', '=', 'votes.result_id')
            ->leftJoin('official_votes', 'official_votes.id', '=', 'results.official_vote_id')
            ->whereHas('vote', fn (Builder $q) => $q->where('council', $vote->council)->whereHas('affair'))
            ->when($actor instanceof Guest, fn (Builder $q) => $q->where('votes.affair_id', $vote->affair_id))
            // Kommission scenarios are no source elsewhere (rule 2, D-103);
            // within the same Entscheid they are.
            ->where(fn (Builder $q) => $q->whereNull('votes.committee_id')->orWhere('scenarios.vote_id', $vote->id))
            ->with(['vote.affair', 'vote.result.officialVote']);

        foreach ($words as $word) {
            $like = self::like($word);
            $query->where(fn (Builder $q) => $q
                ->whereLike('scenarios.name', $like)
                ->orWhereLike('votes.title', $like)
                ->orWhereHas('vote.affair', fn (Builder $a) => self::affairMatches($a, $like)));
        }

        return $query
            ->orderByRaw('CASE WHEN scenarios.vote_id = ? THEN 0 WHEN votes.affair_id = ? THEN 1 ELSE 2 END', [$vote->id, $vote->affair_id])
            ->orderByRaw('COALESCE(official_votes.voted_at, votes.planned_date, votes.created_at) DESC')
            ->orderBy('scenarios.vote_id')->orderByDesc('scenarios.is_main')->orderBy('scenarios.created_at');
    }

    /**
     * @param  list<string>  $words
     * @return Builder<Result>
     */
    private function results(Vote $vote, Actor $actor, array $words): Builder
    {
        $query = Result::query()
            ->select('results.*')
            ->join('official_votes', 'official_votes.id', '=', 'results.official_vote_id')
            ->where('official_votes.council', $vote->council)
            ->whereHas('affair')
            ->when($actor instanceof Guest, fn (Builder $q) => $q->where('results.affair_id', $vote->affair_id))
            ->with(['affair', 'officialVote', 'votes']);

        foreach ($words as $word) {
            // «Resultat» finds results, whatever their title.
            if (mb_strlen($word) > 2 && str_contains('offizielles resultat', $word)) {
                continue;
            }

            $like = self::like($word);
            $query->where(fn (Builder $q) => $q
                ->whereLike('results.title', $like)
                ->orWhereLike('official_votes.subject', $like)
                ->orWhereLike('official_votes.meaning_yes', $like)
                ->orWhere('official_votes.registration_number', $word)
                ->orWhereHas('votes', fn (Builder $v) => $v->whereLike('title', $like))
                ->orWhereHas('affair', fn (Builder $a) => self::affairMatches($a, $like)));
        }

        return $query
            ->orderByRaw('CASE WHEN results.affair_id = ? THEN 1 ELSE 2 END', [$vote->affair_id])
            ->orderByRaw('COALESCE(official_votes.voted_at, results.created_at) DESC')
            ->orderBy('results.id');
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return Builder<covariant \Illuminate\Database\Eloquent\Model>
     */
    private static function affairMatches(Builder $query, string $like): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereLike('title', $like)->orWhereLike('short_number', $like));
    }

    private static function like(string $word): string
    {
        return '%'.addcslashes($word, '%_\\').'%';
    }

    /**
     * Both lists are sorted alike already; a result comes before the scenarios
     * of its vote.
     *
     * @param  Collection<int, Scenario>  $scenarios
     * @param  Collection<int, Result>  $results
     * @return Collection<int, Scenario|Result>
     */
    private function merge(Vote $vote, Collection $scenarios, Collection $results): Collection
    {
        $scopes = ['vote' => 0, 'affair' => 1, 'workspace' => 2];
        $key = fn (Scenario|Result $s): array => [$scopes[$this->scope($vote, $s)], -($this->date($s)?->getTimestamp() ?? 0)];

        /** @var Collection<int, Scenario|Result> $all */
        $all = collect([...$results->all(), ...$scenarios->all()]);

        // sort() is stable: equal keys keep the order of the query.
        return $all->sort(fn (Scenario|Result $a, Scenario|Result $b) => $key($a) <=> $key($b))->values();
    }

    private function scope(Vote $vote, Scenario|Result $source): string
    {
        return match (true) {
            $source instanceof Scenario && $source->vote_id === $vote->id => 'vote',
            ($source instanceof Scenario ? $source->vote->affair_id : $source->affair_id) === $vote->affair_id => 'affair',
            default => 'workspace',
        };
    }

    private function date(Scenario|Result $source): ?CarbonInterface
    {
        return $source instanceof Result
            ? $source->officialVote->voted_at ?? $source->created_at
            : $source->vote->result->officialVote->voted_at ?? $source->vote->planned_date ?? $source->vote->created_at;
    }

    /**
     * @param  Collection<int, Scenario|Result>  $sources
     * @param  list<int>  $memberIds
     * @return list<array<string, mixed>>
     */
    private function present(Vote $vote, Collection $sources, array $memberIds): array
    {
        $expected = [];
        foreach (Assessment::query()->whereIn('scenario_id', $sources->whereInstanceOf(Scenario::class)->map(fn ($s) => $s->getKey()))
            ->whereIn('person_id', $memberIds)->selectRaw('scenario_id, stance, count(*) as n')->groupBy('scenario_id', 'stance')->toBase()->get() as $row) {
            $expected[$row->scenario_id][$row->stance] = (int) $row->n;
        }

        $voted = [];
        foreach (OfficialVoting::query()->whereIn('official_vote_id', $sources->whereInstanceOf(Result::class)->map(fn (Result $r) => $r->official_vote_id))
            ->whereIn('person_id', $memberIds)->selectRaw('official_vote_id, decision, count(*) as n')->groupBy('official_vote_id', 'decision')->toBase()->get() as $row) {
            $stance = ScenarioSource::fromDecision(OfficialDecision::from($row->decision))->value;
            $voted[$row->official_vote_id][$stance] = ($voted[$row->official_vote_id][$stance] ?? 0) + (int) $row->n;
        }

        return array_values($sources->map(function (Scenario|Result $source) use ($vote, $memberIds, $expected, $voted) {
            $scope = $this->scope($vote, $source);
            $affair = $source instanceof Scenario ? $source->vote->affair : $source->affair;
            $about = ['id' => $source->getKey(), 'scope' => $scope, 'affair' => trim("{$affair->short_number} {$affair->title}")];

            if ($source instanceof Scenario) {
                $counts = $expected[$source->id] ?? [];
                if ($scope !== 'vote') {
                    unset($counts[Stance::Absent->value]);
                }

                return [
                    ...$about, 'type' => 'scenario', 'name' => $source->name, 'isMain' => $source->is_main,
                    'vote' => $source->vote->title,
                    'date' => ($source->vote->result->officialVote->voted_at ?? $source->vote->planned_date)?->toIso8601String(),
                    'reference' => null, 'meaningYes' => null, 'meaningNo' => null,
                    // Our position differs: a Ja there probably means a Nein here.
                    'swap' => $source->vote->our_position !== $vote->our_position,
                    'counts' => $this->counts($counts, $memberIds),
                ];
            }

            $positions = $source->votes->map(fn (Vote $v) => $v->our_position)->unique();

            return [
                ...$about, 'type' => 'result', 'name' => $source->title, 'isMain' => false,
                'vote' => null,
                'date' => $source->officialVote->voted_at?->toIso8601String(),
                'reference' => $source->officialVote->registration_number === null ? null : "{$affair->short_number}/{$source->officialVote->registration_number}",
                'meaningYes' => $source->officialVote->meaning_yes, 'meaningNo' => $source->officialVote->meaning_no,
                // Only a vote says what our position was; without one, people have to decide.
                'swap' => $positions->count() === 1 ? $positions->first() !== $vote->our_position : null,
                'counts' => $this->counts($voted[$source->official_vote_id] ?? [], $memberIds),
            ];
        })->all());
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
}
