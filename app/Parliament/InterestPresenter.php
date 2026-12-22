<?php

namespace App\Parliament;

use App\Models\Parliament\LobbywatchGuest;
use App\Models\Parliament\LobbywatchInterest;
use App\Models\Parliament\Person;
use App\Models\Parliament\PersonInterest;
use Illuminate\Support\Collection;

/**
 * Interessenbindungen for the person page and the member dialog (D-100):
 * the parliament's register and, separately, Lobbywatch.ch (CC BY-SA 4.0).
 */
final class InterestPresenter
{
    /** Ties of the register shown in the member dialog. */
    public const DIALOG_LIMIT = 5;

    /**
     * Everything, for the person page.
     *
     * @return array<string, mixed>
     */
    public static function full(Person $person): array
    {
        $register = $person->interests()->get();
        $lobbywatch = self::lobbywatchInterests($person);

        return [
            'register' => [
                'items' => $register->map(self::registerItem(...))->values()->all(),
                'updatedAt' => $register->max('updated_at')?->toIso8601String(),
                'sourceUrl' => $person->biography_url,
            ],
            'lobbywatch' => [
                ...self::lobbywatchHead($person, $lobbywatch),
                'items' => $lobbywatch->map(self::lobbywatchItem(...))->values()->all(),
                'guests' => LobbywatchGuest::query()->where('person_id', $person->id)->orderBy('name')->get()
                    ->map(fn (LobbywatchGuest $guest) => [
                        'name' => $guest->name,
                        'function' => $guest->function,
                        'mandates' => array_map(fn (array $m) => [
                            'organisation' => $m['organisation'],
                            'role' => Lobbywatch::role($m['kind'], $m['function']),
                            'branch' => $m['branch'],
                        ], $guest->mandates),
                    ])->values()->all(),
            ],
        ];
    }

    /**
     * The shortened version for the member dialog on the vote page.
     *
     * @return array<string, mixed>
     */
    public static function summary(Person $person): array
    {
        $register = $person->interests()->get();

        return [
            'register' => [
                'items' => $register->take(self::DIALOG_LIMIT)->map(self::registerItem(...))->values()->all(),
                'total' => $register->count(),
                'sourceUrl' => $person->biography_url,
            ],
            'lobbywatch' => self::lobbywatchHead($person, self::lobbywatchInterests($person), branches: 3),
        ];
    }

    /**
     * @return Collection<int, LobbywatchInterest>
     */
    private static function lobbywatchInterests(Person $person): Collection
    {
        $rank = array_flip(Lobbywatch::EFFECTIVENESS);

        return LobbywatchInterest::query()->where('person_id', $person->id)->get()
            ->sortBy([
                fn (LobbywatchInterest $a, LobbywatchInterest $b) => ($rank[$a->effectiveness] ?? 9) <=> ($rank[$b->effectiveness] ?? 9),
                fn (LobbywatchInterest $a, LobbywatchInterest $b) => strnatcasecmp($a->organisation, $b->organisation),
            ])->values();
    }

    /**
     * Profile link, counts by Wirksamkeit and the Branchen with most ties.
     *
     * @param  Collection<int, LobbywatchInterest>  $interests
     * @return array<string, mixed>
     */
    private static function lobbywatchHead(Person $person, Collection $interests, ?int $branches = null): array
    {
        $counts = [];
        foreach (Lobbywatch::EFFECTIVENESS as $level) {
            $counts[$level] = $interests->where('effectiveness', $level)->count();
        }

        $byBranch = $interests->whereNotNull('branch')->countBy('branch')
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)->sortDesc();

        return [
            'listed' => $person->lobbywatch_id !== null,
            'url' => $person->lobbywatch_url,
            'total' => $interests->count(),
            'counts' => $counts,
            'branches' => $byBranch->take($branches ?? PHP_INT_MAX)
                ->map(fn (int $count, string $name) => ['name' => $name, 'count' => $count])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function registerItem(PersonInterest $tie): array
    {
        return [
            'organisation' => $tie->organisation,
            'legalForm' => $tie->legal_form === 'Keine Angaben' ? null : $tie->legal_form,
            'role' => $tie->role(),
            'paid' => $tie->paid,
            'since' => $tie->date_from?->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function lobbywatchItem(LobbywatchInterest $tie): array
    {
        return [
            'organisation' => $tie->organisation,
            'legalForm' => $tie->legal_form,
            'role' => $tie->role(),
            'description' => $tie->description,
            'branch' => $tie->branch,
            'lobbyGroup' => $tie->lobby_group,
            'effectiveness' => $tie->effectiveness,
            'compensation' => Lobbywatch::compensation($tie->compensation),
            'since' => $tie->date_from?->toDateString(),
        ];
    }
}
