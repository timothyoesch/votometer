<?php

namespace App\Parliament;

use App\Enums\Council;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\CouncilPresidency;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who sits in a council on a given day (PLAN.md §3.2): the basis for every
 * tally. Always date-based, never "currently active".
 */
class Roster
{
    /**
     * Council mandates valid on $day, one per person, with person, canton,
     * and the parl group and party valid on that day.
     *
     * @return Collection<int, CouncilMembership>
     */
    public function members(Council $council, DateTimeInterface|string $day): Collection
    {
        $date = CarbonImmutable::parse($day)->toDateString();

        return CouncilMembership::query()
            ->where('council', $council)
            ->activeOn($date)
            ->with([
                'person.parlGroupMemberships' => fn ($q) => $q->activeOn($date)->with('parlGroup'),
                'person.partyMemberships' => fn ($q) => $q->activeOn($date)->with('party'),
                'canton',
            ])
            ->orderBy('start_date')
            ->get()
            ->unique('person_id')
            ->values();
    }

    public function count(Council $council, DateTimeInterface|string $day): int
    {
        return CouncilMembership::query()
            ->where('council', $council)
            ->activeOn($day)
            ->distinct()
            ->count('person_id');
    }

    public function president(Council $council, DateTimeInterface|string $day): ?CouncilPresidency
    {
        return CouncilPresidency::query()
            ->where('council', $council)
            ->activeOn($day)
            ->with('person')
            ->latest('start_date')
            ->first();
    }
}
