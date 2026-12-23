<?php

namespace App\Parliament;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use RuntimeException;

/**
 * Read-only client for https://api.openparldata.ch (licence CC BY 4.0,
 * «Quelle: OpenParlData.ch»). Used for what the parliament OData lacks:
 * members' languages (D-048) and Council of States votes (D-014).
 */
class OpenParlDataClient
{
    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Active federal members (external_id = PersonNumber).
     *
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function activeFederalPersons(): LazyCollection
    {
        /** @var LazyCollection<int, array<string, mixed>> $persons */
        $persons = $this->paginate('/persons/', ['body_key' => 'CHE', 'active' => 'true', 'limit' => 500])
            ->filter(fn (array $person) => ctype_digit((string) ($person['external_id'] ?? '')));

        return $persons;
    }

    /**
     * OpenParlData's ID of a federal affair (external_id = Business.ID).
     */
    public function federalAffairId(int $parlBusinessId): ?int
    {
        $affair = $this->paginate('/affairs/', ['body_key' => 'CHE', 'external_id' => $parlBusinessId, 'limit' => 1])->first();

        return isset($affair['id']) ? (int) $affair['id'] : null;
    }

    /**
     * Votes of both councils on an affair (group_external_id Council_1, Council_2).
     *
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function votingsOfAffair(int $affairId): LazyCollection
    {
        return $this->paginate("/affairs/{$affairId}/votings", ['limit' => 500]);
    }

    /**
     * OpenParlData's ID of a federal member (external_id = PersonNumber).
     */
    public function federalPersonId(int $personNumber): ?int
    {
        $person = $this->paginate('/persons/', ['body_key' => 'CHE', 'external_id' => $personNumber, 'limit' => 1])->first();

        return isset($person['id']) ? (int) $person['id'] : null;
    }

    /**
     * Every vote one member cast, all years (public member pages, D-109).
     *
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function votesOfPerson(int $personId): LazyCollection
    {
        return $this->paginate("/persons/{$personId}/votes", ['limit' => 500]);
    }

    /**
     * Every vote of the Council of States, newest first (D-109).
     *
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function councilOfStatesVotings(): LazyCollection
    {
        return $this->paginate('/votings/', ['body_key' => 'CHE', 'group_external_id' => 'Council_2', 'limit' => 500]);
    }

    /**
     * One voting by its external ID, e.g. «Council_2_8859».
     *
     * @return array<string, mixed>|null
     */
    public function voting(string $externalId): ?array
    {
        return $this->paginate('/votings/', ['body_key' => 'CHE', 'external_id' => $externalId, 'limit' => 1])->first();
    }

    /**
     * The Geschäft number of an OpenParlData affair, e.g. «26.424».
     */
    public function shortNumberOfAffair(int $affairId): ?string
    {
        $affair = $this->paginate('/affairs/', ['body_key' => 'CHE', 'id' => $affairId, 'limit' => 1])->first();
        $number = $affair['number'] ?? null;

        return is_string($number) && preg_match('/^\d{2}\.\d{3,4}$/', $number) === 1 ? $number : null;
    }

    /**
     * One row per member.
     *
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function votesOfVoting(int $votingId): LazyCollection
    {
        return $this->paginate("/votings/{$votingId}/votes", ['limit' => 500]);
    }

    /**
     * @param  array<string, scalar>  $query
     * @return LazyCollection<int, array<string, mixed>>
     */
    private function paginate(string $path, array $query): LazyCollection
    {
        $url = rtrim((string) config('votometer.parliament.openparldata_url'), '/').$path.'?'.http_build_query($query);

        return LazyCollection::make(function () use ($url) {
            $next = $url;

            while ($next !== null) {
                Log::debug('Parliament API request', ['source' => 'openparldata', 'url' => $next]);

                try {
                    /** @var array{data?: list<array<string, mixed>>, meta?: array<string, mixed>} $body */
                    $body = $this->http
                        ->withUserAgent((string) config('votometer.parliament.user_agent'))
                        ->acceptJson()
                        ->timeout((int) config('votometer.parliament.timeout'))
                        ->retry(min(2, (int) config('votometer.parliament.retries')), 2000, throw: true)
                        ->get($next)
                        ->throw()
                        ->json();
                } catch (RequestException|ConnectionException $e) {
                    throw new RuntimeException('OpenParlData request failed: '.$e->getMessage(), previous: $e);
                }

                foreach ($body['data'] ?? [] as $row) {
                    yield $row;
                }

                $meta = $body['meta'] ?? [];
                $next = ($meta['has_more'] ?? false) && is_string($meta['next_page'] ?? null) ? $meta['next_page'] : null;
            }
        });
    }
}
