<?php

namespace App\Parliament\Sync;

use App\Models\Parliament\LobbywatchGuest;
use App\Models\Parliament\LobbywatchInterest;
use App\Models\Parliament\Person;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Lobbywatch.ch data (D-100, CC BY-SA 4.0): the mapping to our members, their
 * ties with Lobbywatch's classification, and their access-badge holders.
 * Lobbywatch's `parlamentarier.parlament_biografie_id` is our person number.
 * See docs/parliament-api.md §11.
 */
class LobbywatchSync
{
    private const INTEREST_FIELDS = 'id,parlamentarier_id,organisation_name_de,rechtsform,art,funktion_im_gremium,beschreibung,von,bis,verguetung,wirksamkeit,interessengruppe,interessengruppe_branche';

    private const GUEST_FIELDS = 'id,person_id,parlamentarier_id,zutrittsberechtigung_name,funktion,organisation_id,organisation_name_de,art,funktion_im_gremium,bis,interessengruppe_branche';

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * @return array<string, array<string, int>>
     */
    public function run(CarbonImmutable $today): array
    {
        $mapping = $this->syncMapping();

        /** @var array<int, int> $people Lobbywatch id => our person id */
        $people = Person::query()->whereNotNull('lobbywatch_id')->pluck('id', 'lobbywatch_id')->all();

        return [
            'mapping' => $mapping,
            'interests' => $this->syncInterests($people, $today),
            'guests' => $this->syncGuests($people, $today),
        ];
    }

    /**
     * @return array{fetched: int, mapped: int, cleared: int}
     */
    private function syncMapping(): array
    {
        $ids = [];
        foreach ($this->fetch('table/parlamentarier/flat/list', 'id,parlament_biografie_id') as $row) {
            $number = (int) ($row['parlament_biografie_id'] ?? 0);
            $id = (int) ($row['id'] ?? 0);

            if ($number > 0 && $id > 0) {
                $ids[$number] = $id;
            }
        }

        $mapped = 0;
        $cleared = 0;

        DB::transaction(function () use ($ids, &$mapped, &$cleared) {
            $people = Person::query()->get(['id', 'person_number', 'lobbywatch_id']);

            // Clear first: the unique index must not see an id twice mid-way.
            foreach ($people as $person) {
                if ($person->lobbywatch_id !== null && $person->lobbywatch_id !== ($ids[$person->person_number] ?? null)) {
                    $person->update(['lobbywatch_id' => null]);
                    $cleared++;
                }
            }

            foreach ($people as $person) {
                $id = $ids[$person->person_number] ?? null;

                if ($id === null) {
                    continue;
                }

                $mapped++;

                if ($person->lobbywatch_id !== $id) {
                    $person->update(['lobbywatch_id' => $id]);
                }
            }
        });

        return ['fetched' => count($ids), 'mapped' => $mapped, 'cleared' => $cleared];
    }

    /**
     * Today's ties (no `bis`, or one in the future) of mapped members.
     *
     * @param  array<int, int>  $people
     * @return array{fetched: int, upserted: int, deleted: int}
     */
    private function syncInterests(array $people, CarbonImmutable $today): array
    {
        $rows = [];
        $fetched = 0;

        foreach ($this->fetch('relation/interessenbindung_liste/flat/list', self::INTEREST_FIELDS) as $row) {
            $fetched++;
            $person = $people[(int) ($row['parlamentarier_id'] ?? 0)] ?? null;
            $organisation = self::text($row['organisation_name_de'] ?? null);

            if ($person === null || $organisation === null || ! self::current($row['bis'] ?? null, $today)) {
                continue;
            }

            $compensation = is_numeric($row['verguetung'] ?? null) ? (int) $row['verguetung'] : null;

            $rows[] = [
                'lobbywatch_id' => (int) $row['id'],
                'person_id' => $person,
                'organisation' => mb_substr($organisation, 0, 500),
                'legal_form' => self::text($row['rechtsform'] ?? null),
                'kind' => self::text($row['art'] ?? null),
                'function' => self::text($row['funktion_im_gremium'] ?? null),
                'description' => ($description = self::text($row['beschreibung'] ?? null)) === null ? null : mb_substr($description, 0, 500),
                'lobby_group' => self::text($row['interessengruppe'] ?? null),
                'branch' => self::text($row['interessengruppe_branche'] ?? null),
                'effectiveness' => self::text($row['wirksamkeit'] ?? null),
                // Negative values are not documented: treated as unknown.
                'compensation' => $compensation !== null && $compensation >= 0 ? $compensation : null,
                'date_from' => self::date($row['von'] ?? null),
            ];
        }

        return [
            'fetched' => $fetched,
            'upserted' => Upserter::upsert(LobbywatchInterest::class, $rows, ['lobbywatch_id']),
            'deleted' => Upserter::prune(LobbywatchInterest::class, 'lobbywatch_id', array_column($rows, 'lobbywatch_id')),
        ];
    }

    /**
     * One row per badge holder and member, with the holder's current
     * mandates. Former holders are included: the API joins the mandate's
     * dates over the badge's (D-100, GitHub issue #8).
     *
     * @param  array<int, int>  $people
     * @return array{fetched: int, guests: int, deleted: int}
     */
    private function syncGuests(array $people, CarbonImmutable $today): array
    {
        $guests = [];
        $fetched = 0;

        foreach ($this->fetch('relation/zutrittsberechtigung_mit_mandaten/flat/list', self::GUEST_FIELDS) as $row) {
            $fetched++;
            $person = $people[(int) ($row['parlamentarier_id'] ?? 0)] ?? null;
            $guestId = (int) ($row['person_id'] ?? 0);
            $name = self::text($row['zutrittsberechtigung_name'] ?? null);

            if ($person === null || $guestId === 0 || $name === null) {
                continue;
            }

            $key = "{$person}-{$guestId}";
            $guests[$key] ??= [
                'person_id' => $person,
                'lobbywatch_person_id' => $guestId,
                'name' => $name,
                'function' => self::text($row['funktion'] ?? null),
                'mandates' => [],
            ];

            $organisation = self::text($row['organisation_name_de'] ?? null);

            if ($organisation !== null && self::current($row['bis'] ?? null, $today)) {
                $guests[$key]['mandates'][$organisation."\0".($row['art'] ?? '')] = [
                    'organisation' => $organisation,
                    'kind' => self::text($row['art'] ?? null),
                    'function' => self::text($row['funktion_im_gremium'] ?? null),
                    'branch' => self::text($row['interessengruppe_branche'] ?? null),
                ];
            }
        }

        $rows = array_map(fn (array $guest) => [
            ...$guest,
            'mandates' => json_encode(array_values($guest['mandates']), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ], array_values($guests));

        $existing = LobbywatchGuest::query()->count();

        if ($existing > 0 && count($rows) < $existing * 0.5) {
            throw new RuntimeException(sprintf('Refusing to replace Lobbywatch guests: the API returned %d, we have %d.', count($rows), $existing));
        }

        $deleted = 0;
        DB::transaction(function () use ($rows, $guests, &$deleted) {
            Upserter::upsert(LobbywatchGuest::class, $rows, ['person_id', 'lobbywatch_person_id']);

            $keep = array_flip(array_keys($guests));
            foreach (LobbywatchGuest::query()->get(['id', 'person_id', 'lobbywatch_person_id']) as $guest) {
                if (! isset($keep["{$guest->person_id}-{$guest->lobbywatch_person_id}"])) {
                    $guest->delete();
                    $deleted++;
                }
            }
        });

        return ['fetched' => $fetched, 'guests' => count($rows), 'deleted' => $deleted];
    }

    /**
     * All published records of a list endpoint.
     *
     * @return list<array<string, mixed>>
     */
    private function fetch(string $path, string $fields): array
    {
        $url = rtrim((string) config('votometer.parliament.lobbywatch.api_url'), '/')
            ."/{$path}?limit=none&select_fields={$fields}";

        Log::debug('Lobbywatch API request', ['url' => $url]);

        try {
            $json = $this->http
                ->withUserAgent((string) config('votometer.parliament.user_agent'))
                ->acceptJson()
                ->timeout((int) config('votometer.parliament.timeout'))
                ->retry(2, 2000)
                ->get($url)->throw()->json();
        } catch (RequestException|ConnectionException $e) {
            throw new RuntimeException('Lobbywatch API request failed: '.$e->getMessage(), previous: $e);
        }

        if (! is_array($json) || ($json['success'] ?? false) !== true || ! is_array($json['data'] ?? null) || $json['data'] === []) {
            throw new RuntimeException("Unexpected Lobbywatch response from {$path}.");
        }

        /** @var list<array<string, mixed>> $data */
        $data = array_values($json['data']);

        return $data;
    }

    private static function current(mixed $until, CarbonImmutable $today): bool
    {
        return ! is_string($until) || $until === '' || $until >= $today->toDateString();
    }

    private static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value, $match) === 1 ? $match[0] : null;
    }
}
