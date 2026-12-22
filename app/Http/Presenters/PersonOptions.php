<?php

namespace App\Http\Presenters;

use App\Enums\Council;
use App\Models\Parliament\CouncilMembership;
use App\Parliament\Roster;
use DateTimeInterface;

/**
 * Ratsmitglieder as options for a SearchableSelect: «Name Vorname» with
 * parl group, canton and council (public data).
 */
final class PersonOptions
{
    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function members(Roster $roster, Council $council, DateTimeInterface|string $day): array
    {
        return array_values($roster->members($council, $day)
            ->map(fn (CouncilMembership $m) => [
                'value' => (string) $m->person_id,
                'label' => trim($m->person->last_name.' '.$m->person->first_name),
                'description' => implode(' · ', array_filter([
                    $m->person->parlGroupMemberships->first()?->parlGroup->abbreviation,
                    $m->canton?->abbreviation,
                    $m->council->value,
                ])),
            ])
            ->all());
    }
}
