<?php

namespace App\Parliament;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use RuntimeException;
use Throwable;

/**
 * Read-only client for https://ws.parlament.ch/odata.svc (OData v2).
 *
 * Quirks handled here (docs/parliament-api.md §2):
 * - responses come as {"d": {"results": [...], "__next": ...}} or as a bare {"d": [...]}
 * - at most 1'000 rows per response, continued via `__next`
 * - dates as "/Date(1701648000000)/" (UTC midnight of the calendar date)
 * - the first request of a session can be slow (long timeout, retries)
 */
class ODataClient
{
    public function __construct(private readonly HttpFactory $http) {}

    /**
     * All rows of an entity set, following `__next` links.
     *
     * @param  array<string, string|int>  $query  Extra query options, e.g. ['$orderby' => 'ID'].
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function rows(string $entity, string $filter, array $query = []): LazyCollection
    {
        $url = $this->baseUrl().'/'.$entity.'?'.http_build_query(
            ['$filter' => $filter, ...$query, '$format' => 'json'],
            encoding_type: PHP_QUERY_RFC3986,
        );

        return LazyCollection::make(function () use ($url) {
            $next = $url;

            while ($next !== null) {
                $body = $this->fetch($next);
                $data = $body['d'] ?? null;

                if (! is_array($data)) {
                    throw new RuntimeException("Unexpected OData response from {$next}.");
                }

                $isList = array_is_list($data);
                $rows = $isList ? $data : ($data['results'] ?? []);

                foreach ($rows as $row) {
                    yield $row;
                }

                $next = $isList ? null : $this->nextUrl($data['__next'] ?? null);
            }
        });
    }

    /**
     * Rows of an entity in one language, e.g. ('Canton', 'DE').
     *
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function rowsIn(string $entity, string $language, ?string $filter = null): LazyCollection
    {
        $languageFilter = "Language eq '{$language}'";

        return $this->rows($entity, $filter === null ? $languageFilter : "{$languageFilter} and ({$filter})");
    }

    /**
     * Calendar date of an OData date value ("/Date(1701648000000)/"), or null.
     */
    public static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/\/Date\((-?\d+)/', $value, $match) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromTimestampMsUTC((int) $match[1])->startOfDay();
    }

    /**
     * Point in time of an OData date value (UTC), in the app's time zone.
     */
    public static function dateTime(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/\/Date\((-?\d+)/', $value, $match) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromTimestampMs((int) $match[1], (string) config('app.timezone'));
    }

    /**
     * Trimmed string, or null for null/empty values.
     */
    public static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(string $url): array
    {
        // One line per request, to see what the reuse window saves (D-094).
        Log::debug('Parliament API request', ['source' => 'odata', 'url' => $url]);

        try {
            /** @var array<string, mixed> $json */
            $json = $this->request()->get($url)->throw()->json() ?? [];

            return $json;
        } catch (RequestException|ConnectionException $e) {
            throw new RuntimeException('Parliament API request failed: '.$e->getMessage(), previous: $e);
        }
    }

    private function request(): PendingRequest
    {
        $config = config('votometer.parliament');

        return $this->http
            ->withUserAgent((string) $config['user_agent'])
            ->acceptJson()
            ->timeout((int) $config['timeout'])
            ->retry(
                (int) $config['retries'],
                fn (int $attempt) => $attempt * 2000,
                fn (Throwable $e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()),
            );
    }

    private function nextUrl(mixed $next): ?string
    {
        if (! is_string($next) || $next === '') {
            return null;
        }

        return str_contains($next, '$format=') ? $next : $next.'&$format=json';
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('votometer.parliament.odata_url'), '/');
    }
}
