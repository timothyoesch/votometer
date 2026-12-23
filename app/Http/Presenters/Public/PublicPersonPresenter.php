<?php

namespace App\Http\Presenters\Public;

use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use Carbon\CarbonImmutable;

/**
 * Ratsmitglieder on the public pages (D-109): official tables only.
 */
class PublicPersonPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function item(CouncilMembership $membership): array
    {
        $person = $membership->person;
        $group = $person->parlGroupMemberships->first()?->parlGroup;

        return [
            'personNumber' => $person->person_number,
            'name' => $person->full_name,
            'lastName' => $person->last_name,
            'firstName' => $person->first_name,
            'council' => $membership->council->value,
            'canton' => $membership->canton?->abbreviation,
            'parlGroup' => $group === null ? null : ['abbreviation' => $group->abbreviation, 'name' => $group->name_de, 'color' => $group->color],
            'party' => $person->partyMemberships->first()?->party->abbreviation,
            'portrait' => self::portrait($person),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Person $person): array
    {
        $today = CarbonImmutable::today();
        $person->loadMissing(['currentCouncilMembership.canton', 'currentParlGroupMembership.parlGroup', 'currentPartyMembership.party', 'committeeMemberships.committee']);

        return [
            'personNumber' => $person->person_number,
            'name' => $person->full_name,
            'portrait' => self::portrait($person),
            'portraitSource' => $person->portrait_source_url,
            'biographyUrl' => $person->biography_url,
            'council' => $person->currentCouncilMembership?->council->value,
            'councilLabel' => $person->currentCouncilMembership?->council->label(),
            'canton' => $person->currentCouncilMembership?->canton?->name_de,
            'parlGroup' => $person->currentParlGroupMembership?->parlGroup->name_de,
            'party' => $person->currentPartyMembership?->party->name_de,
            'committees' => array_values($person->committeeMemberships
                ->filter(fn (CommitteeMembership $m) => $m->isActiveOn($today))
                ->map(fn (CommitteeMembership $m) => trim(($m->committee->abbreviation ?? $m->committee->name_de).($m->function_code === CommitteeMembership::FUNCTION_PRESIDENT ? ' ('.$m->function.')' : '')))
                ->unique()->values()->all()),
        ];
    }

    public static function portrait(Person $person): ?string
    {
        return $person->portrait_path === null ? null : route('public.portraits.show', $person->person_number);
    }
}
