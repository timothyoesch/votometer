<?php

namespace App\Parliament;

use App\Enums\Council;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Checks the council rosters after a sync (D-018). No fixed member counts:
 * seats can be vacant (deaths, resignations, election to the Bundesrat).
 *
 * - errors: broken invariants; the sync run is marked as failed
 * - warnings: worth a look, not fatal
 * - per council: active members, vacancies (with the person who left),
 *   announced departures and arrivals
 *
 * Messages are stored as codes with parameters and translated in the UI
 * (lang/de/parliament.php, "health").
 */
class RosterHealthCheck
{
    public function __construct(private readonly Roster $roster) {}

    /**
     * @return array{
     *     day: string,
     *     errors: list<array<string, mixed>>,
     *     warnings: list<array<string, mixed>>,
     *     councils: array<string, array<string, mixed>>
     * }
     */
    public function check(CarbonImmutable $day, bool $checkSeats = true): array
    {
        $errors = [];
        $warnings = [];
        $councils = [];
        $activeByCouncil = [];

        foreach (Council::cases() as $council) {
            $members = $this->roster->members($council, $day);
            $activeByCouncil[$council->value] = $members->pluck('person_id')->all();

            $errors = [...$errors, ...$this->memberErrors($council, $members, $day)];

            if ($checkSeats) {
                $errors = [...$errors, ...$this->seatErrors($council, $members)];
            }

            if ($council === Council::SR) {
                $errors = [...$errors, ...$this->cantonSeatErrors($members)];
            }

            $president = $this->roster->president($council, $day);

            if ($president === null) {
                $warnings[] = ['code' => 'no_president', 'council' => $council->value];
            }

            $vacancies = $this->vacancies($council, $day);
            $open = $council->size() - $members->count();

            if ($open < 0) {
                $errors[] = ['code' => 'too_many_members', 'council' => $council->value, 'count' => $members->count(), 'size' => $council->size()];
            } elseif ($open !== count($vacancies)) {
                $warnings[] = ['code' => 'vacancies_unexplained', 'council' => $council->value, 'open' => $open, 'explained' => count($vacancies)];
            }

            $councils[$council->value] = [
                'size' => $council->size(),
                'active' => $members->count(),
                'open_seats' => max(0, $open),
                'president' => $president?->person->full_name,
                'vacancies' => $vacancies,
                'upcoming' => $this->upcoming($council, $day),
            ];
        }

        foreach (array_intersect($activeByCouncil['NR'], $activeByCouncil['SR']) as $personId) {
            $errors[] = ['code' => 'in_both_councils', 'person' => $this->name($personId)];
        }

        return ['day' => $day->toDateString(), 'errors' => $errors, 'warnings' => $warnings, 'councils' => $councils];
    }

    /**
     * One mandate, one canton, one parl group and one party per member.
     *
     * @param  Collection<int, CouncilMembership>  $members
     * @return list<array<string, mixed>>
     */
    private function memberErrors(Council $council, Collection $members, CarbonImmutable $day): array
    {
        $errors = [];

        $duplicates = CouncilMembership::query()
            ->where('council', $council)
            ->activeOn($day)
            ->selectRaw('person_id, count(*) as mandates')
            ->groupBy('person_id')
            ->havingRaw('count(*) > 1')
            ->pluck('person_id');

        foreach ($duplicates as $personId) {
            $errors[] = ['code' => 'several_mandates', 'council' => $council->value, 'person' => $this->name((int) $personId)];
        }

        foreach ($members as $membership) {
            $person = $membership->person;
            $params = ['council' => $council->value, 'person' => "{$person->full_name} ({$person->person_number})"];

            if ($membership->canton_id === null) {
                $errors[] = ['code' => 'no_canton', ...$params];
            }

            $groups = $person->parlGroupMemberships->count();
            if ($groups !== 1) {
                $errors[] = ['code' => $groups === 0 ? 'no_parl_group' : 'several_parl_groups', ...$params];
            }

            $parties = $person->partyMemberships->count();
            if ($parties !== 1) {
                $errors[] = ['code' => $parties === 0 ? 'no_party' : 'several_parties', ...$params];
            }
        }

        return $errors;
    }

    /**
     * Every member has a seat, no seat is used twice. Only meaningful for
     * today: seat numbers are not historised.
     *
     * @param  Collection<int, CouncilMembership>  $members
     * @return list<array<string, mixed>>
     */
    private function seatErrors(Council $council, Collection $members): array
    {
        $errors = [];

        foreach ($members->whereNull('seat_number') as $membership) {
            $errors[] = ['code' => 'no_seat', 'council' => $council->value, 'person' => "{$membership->person->full_name} ({$membership->person->person_number})"];
        }

        $seats = CouncilMembership::query()->where('council', $council)->whereNotNull('seat_number')->pluck('seat_number');

        foreach ($seats->duplicates()->unique() as $seat) {
            $errors[] = ['code' => 'seat_used_twice', 'council' => $council->value, 'seat' => $seat];
        }

        return $errors;
    }

    /**
     * Council of States: two seats per canton, one for the six former half
     * cantons (BV Art. 150).
     *
     * @param  Collection<int, CouncilMembership>  $members
     * @return list<array<string, mixed>>
     */
    private function cantonSeatErrors(Collection $members): array
    {
        $halfCantons = (array) config('votometer.parliament.half_cantons');
        $errors = [];

        foreach ($members->groupBy(fn (CouncilMembership $m): string => (string) $m->canton?->abbreviation) as $canton => $group) {
            $limit = in_array($canton, $halfCantons, true) ? 1 : 2;

            if ($group->count() > $limit) {
                $errors[] = ['code' => 'too_many_for_canton', 'council' => 'SR', 'canton' => $canton, 'count' => $group->count(), 'limit' => $limit];
            }
        }

        return $errors;
    }

    /**
     * Seats left by someone who has no successor yet. A departure is paired
     * with the next arrival from the same canton; what remains is vacant.
     *
     * @return list<array{canton: string|null, person: string, person_number: int, left_on: string}>
     */
    private function vacancies(Council $council, CarbonImmutable $day): array
    {
        $since = $day->subDays((int) config('votometer.parliament.vacancy_lookback_days'));
        $activeIds = CouncilMembership::query()->where('council', $council)->activeOn($day)->pluck('person_id')->flip();

        $departures = CouncilMembership::query()
            ->where('council', $council)
            ->whereBetween('end_date', [$since->toDateString(), $day->subDay()->toDateString()])
            ->with(['person', 'canton'])
            ->orderBy('end_date')
            ->get()
            // Re-elected or moved within the council: not a departure.
            ->reject(fn (CouncilMembership $m) => $activeIds->has($m->person_id));

        $arrivals = CouncilMembership::query()
            ->where('council', $council)
            ->whereBetween('start_date', [$since->toDateString(), $day->toDateString()])
            ->orderBy('start_date')
            ->get()
            // A new mandate of the same person right after the old one is a continuation.
            ->reject(fn (CouncilMembership $m) => CouncilMembership::query()
                ->where('council', $council)
                ->where('person_id', $m->person_id)
                ->where('end_date', $m->start_date->subDay()->toDateString())
                ->exists());

        $open = $departures->values()->all();

        foreach ($arrivals as $arrival) {
            foreach ($open as $index => $departure) {
                if ($departure->canton_id === $arrival->canton_id && $departure->end_date?->lt($arrival->start_date)) {
                    unset($open[$index]);

                    break;
                }
            }
        }

        return array_values(array_map(fn (CouncilMembership $m) => [
            'canton' => $m->canton?->abbreviation,
            'person' => $m->person->full_name,
            'person_number' => $m->person->person_number,
            'left_on' => (string) $m->end_date?->toDateString(),
        ], $open));
    }

    /**
     * Announced changes: members with a leaving date, successors with a later start.
     *
     * @return list<array{type: string, canton: string|null, person: string, date: string}>
     */
    private function upcoming(Council $council, CarbonImmutable $day): array
    {
        $leaving = CouncilMembership::query()
            ->where('council', $council)
            ->activeOn($day)
            ->whereNotNull('end_date')
            ->with(['person', 'canton'])
            ->get()
            ->map(fn (CouncilMembership $m) => ['type' => 'leaves', 'canton' => $m->canton?->abbreviation, 'person' => $m->person->full_name, 'date' => (string) $m->end_date?->toDateString()]);

        $joining = CouncilMembership::query()
            ->where('council', $council)
            ->where('start_date', '>', $day->toDateString())
            ->with(['person', 'canton'])
            ->get()
            ->map(fn (CouncilMembership $m) => ['type' => 'joins', 'canton' => $m->canton?->abbreviation, 'person' => $m->person->full_name, 'date' => $m->start_date->toDateString()]);

        return array_values($leaving->concat($joining)->sortBy('date')->all());
    }

    private function name(int $personId): string
    {
        $person = Person::query()->find($personId);

        return $person === null ? "#{$personId}" : "{$person->full_name} ({$person->person_number})";
    }
}
