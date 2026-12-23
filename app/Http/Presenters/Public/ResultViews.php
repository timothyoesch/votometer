<?php

namespace App\Http\Presenters\Public;

use App\Enums\Council;
use App\Enums\OfficialDecision;
use App\Models\Parliament\Committee;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\OfficialVoting;
use App\Models\Parliament\Person;
use App\Parliament\Roster;
use App\Parliament\SeatHistory;

/**
 * The views of an official result: list, Fraktion, Kanton, Kommission and
 * Sitzplan (D-097). Official data only, so the workspace and the public
 * pages (D-109) share it.
 */
class ResultViews
{
    public function __construct(
        private readonly Roster $roster,
        private readonly SeatHistory $seats,
    ) {}

    /**
     * Everyone who took part, shaped like the members of a vote and with their
     * decision, for the views of a result (D-097): parl group, canton, seat
     * and committees as on the day of the vote. Needs no workspace, so the
     * public pages can use it too.
     *
     * @param  callable(Person): (string|null)  $portrait
     * @return array{members: list<array<string, mixed>>, committees: list<array{id: int, name: string, title: string}>, seatMap: array<string, mixed>|null}
     */
    public function views(OfficialVote $official, callable $portrait): array
    {
        $day = ($official->voted_at ?? now())->toDateString();
        $council = $official->council;
        $votings = $official->votings()->with(['person.committeeMemberships' => fn ($q) => $q->activeOn($day)])->get();
        $roster = $this->roster->members($council, $day)->keyBy('person_id');
        $seats = $this->seats->on($council, $day);
        $president = $this->roster->president($council, $day)?->person_id;

        $members = $votings->toBase()->map(function (OfficialVoting $v) use ($roster, $seats, $president, $portrait) {
            $person = $v->person;
            /** @var CouncilMembership|null $membership */
            $membership = $roster[$v->person_id] ?? null;
            $group = $membership?->person->parlGroupMemberships->first()?->parlGroup;

            return [
                'id' => $person->id,
                // For the public member pages (D-109).
                'personNumber' => $person->person_number,
                'name' => $person->full_name,
                'firstName' => $person->first_name,
                'lastName' => $person->last_name,
                'canton' => $membership?->canton?->abbreviation,
                'parlGroup' => $group === null ? null : ['id' => $group->id, 'abbreviation' => $group->abbreviation, 'name' => $group->name_de, 'color' => $group->color],
                'party' => $membership?->person->partyMemberships->first()?->party->abbreviation,
                'gender' => $person->gender,
                'language' => $person->language,
                'seat' => $seats[$person->id] ?? null,
                'isPresident' => $v->decision === OfficialDecision::President || $president === $person->id,
                'portrait' => $portrait($person),
                'portraitSource' => $person->portrait_source_url,
                'committees' => array_values($person->committeeMemberships->pluck('committee_id')->unique()->all()),
                'decision' => $v->decision->value,
            ];
        })->sortBy(fn (array $m) => "{$m['lastName']} {$m['firstName']}", SORT_LOCALE_STRING)->values();

        // The council's main permanent committees (D-097); subcommittees and
        // delegations would only repeat their members.
        $committees = Committee::query()
            ->whereIn('id', $members->pluck('committees')->flatten()->unique())
            ->where('council', $council)
            ->where('type', Committee::TYPE_PERMANENT)
            ->where('is_subcommittee', false)
            ->get()
            ->map(fn (Committee $c) => ['id' => $c->id, 'name' => $c->abbreviation ?? $c->name_de, 'title' => $c->name_de])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return [
            'members' => array_values($members->all()),
            'committees' => array_values($committees->all()),
            'seatMap' => self::seatMap($council),
        ];
    }

    /**
     * The static seat skeleton (D-017), filled in the browser.
     *
     * @return array<string, mixed>|null
     */
    public static function seatMap(Council $council): ?array
    {
        $path = resource_path('seat-maps/'.strtolower($council->value).'.json');

        if (! is_file($path)) {
            return null;
        }

        /** @var array<string, mixed> $map */
        $map = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return ['viewBox' => $map['viewBox'], 'seats' => $map['seats']];
    }
}
