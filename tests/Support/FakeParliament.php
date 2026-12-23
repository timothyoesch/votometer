<?php

namespace Tests\Support;

use App\Jobs\Parliament\SyncParliamentMembersJob;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Answers requests to the parliament OData service and portrait URLs from the
 * recorded fixtures in tests/Fixtures/parlament (see
 * scripts/fixtures/record-parliament.mjs). Fixture day: 12.12.2026.
 */
class FakeParliament
{
    public const FIXTURE_DAY = '2026-12-12';

    /** OData entity => fixture name (without -de/-fr.json). */
    private const FILES = [
        'Canton' => 'cantons',
        'Party' => 'parties',
        'ParlGroup' => 'parl-groups',
        'Committee' => 'committees',
        'Tags' => 'tags',
        'BusinessType' => 'business-types',
        'MemberCouncilHistory' => 'roster-member-council-history',
        'Person' => 'roster-persons',
        'MemberParlGroupHistory' => 'roster-member-parl-group-history',
        'MemberPartyHistory' => 'roster-member-party-history',
        'MemberCommitteeHistory' => 'roster-member-committee-history',
        'SeatOrganisationNr' => 'seat-organisation-nr',
        'SeatOrganisationSr' => 'seat-organisation-sr',
        'Voting' => 'voting-colour-gl',
        'Session' => 'sessions',
        'PersonInterest' => 'person-interests',
        'LegislativePeriod' => 'legislative-periods',
    ];

    /** Affair entities: fixture prefix, e.g. business-21.426-de.json. */
    private const AFFAIR_FILES = [
        'Business' => 'business',
        'Bill' => 'bills',
        'RelatedBusiness' => 'related-business',
        'Rapporteur' => 'rapporteurs',
        'Vote' => 'votes',
    ];

    /** Affairs with fixtures: Business.ID => short number. */
    private const AFFAIRS = [20210426 => '21.426'];

    /** Votings with fixtures: OData Vote.ID => fixture name. */
    private const VOTINGS = [33896 => 'votings-vote-33896'];

    /** Members who have left the council since the fixture votes of 2024. */
    private const FORMER_FILES = [
        'MemberCouncilHistory' => 'former-member-council-history',
        'Person' => 'former-persons',
        'MemberParlGroupHistory' => 'former-member-parl-group-history',
        'MemberPartyHistory' => 'former-member-party-history',
    ];

    private bool $former = false;

    /** @var array<string, Closure(array<string, mixed>): array<string, mixed>> */
    private array $transforms = [];

    /** @var array<string, PromiseInterface> */
    private array $responses = [];

    /** @var (Closure(string): PromiseInterface)|null */
    private ?Closure $portraits = null;

    /** @var list<string> */
    public array $requested = [];

    private bool $businessById = true;

    public static function make(): self
    {
        return new self;
    }

    /**
     * Change the decoded fixture of an entity before it is served, e.g. to
     * remove rows: fn (array $body) => ...
     *
     * @param  Closure(array<string, mixed>): array<string, mixed>  $transform
     */
    public function withoutBusinessById(): self
    {
        $this->businessById = false;

        return $this;
    }

    public function transform(string $entity, Closure $transform): self
    {
        $this->transforms[$entity] = $transform;

        return $this;
    }

    /**
     * Also serve the members who voted on 33896 but are not in the council
     * any more, like the real service does.
     */
    public function withFormerMembers(): self
    {
        $this->former = true;

        return $this;
    }

    /**
     * Serve a fixed response for an entity (e.g. a server error).
     */
    public function respond(string $entity, PromiseInterface $response): self
    {
        $this->responses[$entity] = $response;

        return $this;
    }

    /** The instance that answers; Http::fake() stacks callbacks, so later fakes must win. */
    private static ?self $current = null;

    /**
     * Answer portrait requests yourself: fn (string $url) => Http::response(...).
     *
     * @param  Closure(string): PromiseInterface  $responder
     */
    public function portraits(Closure $responder): self
    {
        $this->portraits = $responder;

        return $this;
    }

    public function fake(): self
    {
        self::$current = $this;
        Http::fake(fn (Request $request) => self::$current?->handle($request));

        return $this;
    }

    /**
     * The members sync as a starting point for tests (D-109). Without
     * transforms or fixed responses its outcome depends only on the fixtures
     * and the clock, so it runs once per test process, former members and
     * time; later calls restore the rows it wrote. Tests of the sync itself
     * dispatch SyncParliamentMembersJob directly.
     */
    public function syncMembers(): self
    {
        if (self::$current !== $this) {
            throw new RuntimeException('FakeParliament: call fake() before syncMembers()');
        }

        $sync = fn () => SyncParliamentMembersJob::dispatchSync();

        if ($this->transforms !== [] || $this->responses !== [] || $this->portraits !== null) {
            $sync();

            return $this;
        }

        MemberSyncSnapshot::run(($this->former ? 'former' : 'current').'@'.now()->format('Y-m-d H:i:s.u'), $sync);

        return $this;
    }

    /**
     * Rows of a fixture, for assertions.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(string $file): array
    {
        return self::rowsOf(self::load($file));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private static function rowsOf(array $body): array
    {
        $data = $body['d'];

        return array_is_list($data) ? $data : $data['results'];
    }

    /**
     * Affairs, votings and votes of OpenParlData; empty without a fixture.
     *
     * @return array<string, mixed>
     */
    private function openParlData(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $path = (string) parse_url($url, PHP_URL_PATH);

        $file = match (true) {
            $path === '/v1/affairs/' => match ($query['external_id'] ?? $query['id'] ?? null) {
                '20260042', '280490' => 'affair-26.042',
                '20210426', '157733' => 'affair-21.426',
                default => null,
            },
            // Public pages (D-109): the Council of States' votings, one member's votes.
            $path === '/v1/votings/' => 'votings-council-2',
            preg_match('#^/v1/persons/(\d+)/votes$#', $path, $m) === 1 => "votes-of-person-{$m[1]}",
            preg_match('#^/v1/affairs/(\d+)/votings$#', $path, $m) === 1 => "votings-of-affair-{$m[1]}",
            preg_match('#^/v1/votings/(\d+)/votes$#', $path, $m) === 1 => "votes-of-voting-{$m[1]}",
            default => throw new RuntimeException("FakeParliament: unexpected request {$url}"),
        };

        $file = base_path("tests/Fixtures/openparldata/{$file}.json");
        $body = is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : ['data' => [], 'meta' => []];

        if ($path === '/v1/votings/' && isset($query['external_id'])) {
            $body['data'] = array_values(array_filter($body['data'], fn (array $row) => $row['external_id'] === $query['external_id']));
        }

        return isset($this->transforms['OpenParlData']) ? ($this->transforms['OpenParlData'])($body) : $body;
    }

    private function handle(Request $request): PromiseInterface
    {
        $url = $request->url();
        $this->requested[] = $url;

        if (str_starts_with($url, 'https://api.openparldata.ch/v1/persons/') && ! str_contains((string) parse_url($url, PHP_URL_PATH), '/votes')) {
            $body = json_decode((string) file_get_contents(base_path('tests/Fixtures/openparldata/persons-active-che.json')), true);
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            // One member by person number (D-109).
            if (isset($query['external_id'])) {
                $body['data'] = array_values(array_filter($body['data'], fn (array $row) => (string) $row['external_id'] === (string) $query['external_id']));
            }

            return $this->responses['OpenParlData'] ?? Http::response($body);
        }

        if (str_starts_with($url, 'https://cms.lobbywatch.ch/')) {
            return $this->lobbywatch($url);
        }

        if (str_starts_with($url, 'https://api.openparldata.ch/v1/')) {
            return $this->responses['OpenParlData'] ?? Http::response($this->openParlData($url));
        }

        if (str_contains($url, '/sitecollectionimages/profil/portrait-260/')) {
            if ($this->portraits !== null) {
                return ($this->portraits)($url);
            }

            return Http::response((string) file_get_contents(base_path('tests/Fixtures/parlament/portrait.jpg')), 200, ['Content-Type' => 'image/jpeg']);
        }

        if (preg_match('#/odata\.svc/(\w+)\?#', $url, $match) !== 1) {
            throw new RuntimeException("FakeParliament: unexpected request {$url}");
        }

        $entity = $match[1];

        if (isset($this->responses[$entity])) {
            return $this->responses[$entity];
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $filter = (string) ($query['$filter'] ?? '');
        $language = preg_match("/Language eq '(\w+)'/", $filter, $lang) === 1 ? strtolower($lang[1]) : 'de';

        if ($entity === 'Resolution') {
            // Filtered by bill GUIDs, like the importer asks (D-094).
            $body = ['d' => ['results' => array_values(array_filter(
                self::rows('resolutions-21.426-de.json'),
                fn (array $row) => str_contains($filter, "guid'{$row['IdBill']}'"),
            ))]];
        } elseif ($entity === 'Vote' && preg_match('/IdLegislativePeriod eq (\d+)|ID eq (\d+)/', $filter, $match) === 1) {
            // Public pages (D-109): the votes of a legislature, or one by its ID.
            $body = ['d' => ['results' => array_values(array_filter(
                array_merge(...array_map(fn (string $short) => self::rows("votes-{$short}-de.json"), array_values(self::AFFAIRS))),
                fn (array $row) => ($match[2] ?? '') !== '' ? (string) $row['ID'] === $match[2] : (string) ($row['IdLegislativePeriod'] ?? '') === $match[1],
            ))]];
        } elseif ($entity === 'Voting' && preg_match('/PersonNumber eq (\d+)/', $filter, $person) === 1) {
            // One member's votes (D-109), from the recorded votings.
            $body = ['d' => ['results' => array_values(array_filter(
                array_merge(...array_map(fn (string $file) => self::rows("{$file}-de.json"), array_values(self::VOTINGS))),
                fn (array $row) => (string) $row['PersonNumber'] === $person[1],
            ))]];
        } elseif ($entity === 'Vote' && preg_match('/RegistrationNumber eq (\d+)/', $filter, $number) === 1) {
            // A National Council vote by its number alone (D-095).
            $body = ['d' => ['results' => array_values(array_filter(
                array_merge(...array_map(fn (string $short) => self::rows("votes-{$short}-de.json"), array_values(self::AFFAIRS))),
                fn (array $row) => (string) $row['RegistrationNumber'] === $number[1],
            ))]];
        } elseif (isset(self::AFFAIR_FILES[$entity])) {
            $body = $this->affairBody($entity, $filter, $language);
        } elseif ($entity === 'Voting' && preg_match('/IdVote eq (\d+)/', $filter, $vote) === 1) {
            $body = isset(self::VOTINGS[(int) $vote[1]]) ? self::load(self::VOTINGS[(int) $vote[1]].'-de.json') : ['d' => ['results' => []]];
        } elseif (isset(self::FILES[$entity])) {
            $body = self::load(self::FILES[$entity].'-'.$language.'.json');

            if ($this->former && isset(self::FORMER_FILES[$entity])) {
                $body = ['d' => ['results' => [...self::rowsOf($body), ...self::rows(self::FORMER_FILES[$entity].'-de.json')]]];
            }
        } else {
            throw new RuntimeException("FakeParliament: no fixture for entity {$entity}");
        }

        if (isset($this->transforms[$entity])) {
            $body = ($this->transforms[$entity])($body);
        }

        return Http::response($body);
    }

    /**
     * Lobbywatch dataIF (D-100): fixtures per list; `respond('Lobbywatch…')`
     * overrides one (e.g. `Lobbywatch:interessenbindung_liste`) or all.
     */
    private function lobbywatch(string $url): PromiseInterface
    {
        $lists = [
            'parlamentarier' => 'parlamentarier-ids',
            'interessenbindung_liste' => 'interessenbindungen',
            'zutrittsberechtigung_mit_mandaten' => 'zutrittsberechtigte',
        ];

        if (preg_match('#/json/(?:table|relation)/(\w+)/flat/list\?#', $url, $match) !== 1 || ! isset($lists[$match[1]])) {
            throw new RuntimeException("FakeParliament: unexpected Lobbywatch request {$url}");
        }

        $override = $this->responses['Lobbywatch:'.$match[1]] ?? $this->responses['Lobbywatch'] ?? null;

        if ($override !== null) {
            return $override;
        }

        $body = json_decode((string) file_get_contents(base_path("tests/Fixtures/lobbywatch/{$lists[$match[1]]}.json")), true);

        if (isset($this->transforms['Lobbywatch:'.$match[1]])) {
            $body = ($this->transforms['Lobbywatch:'.$match[1]])($body);
        }

        return Http::response($body);
    }

    /**
     * Fixture of an affair entity, found by short number, Business.ID or
     * BusinessNumber in the
     * filter; an empty result for affairs without fixtures (like the real API).
     *
     * @return array<string, mixed>
     */
    private function affairBody(string $entity, string $filter, string $language): array
    {
        $shortNumber = null;

        if (preg_match("/BusinessShortNumber eq '([^']+)'/", $filter, $match) === 1) {
            $shortNumber = $match[1];
        } elseif (preg_match('/BusinessNumber eq (\d+)/', $filter, $match) === 1
            || ($this->businessById && preg_match('/(?<![A-Za-z])ID eq (\d+)/', $filter, $match) === 1)) {
            $shortNumber = self::AFFAIRS[(int) $match[1]] ?? null;
        }

        $file = self::AFFAIR_FILES[$entity]."-{$shortNumber}-{$language}.json";

        if ($shortNumber === null || ! is_file(base_path("tests/Fixtures/parlament/{$file}"))) {
            return ['d' => ['results' => []]];
        }

        return self::load($file);
    }

    /**
     * @return array<string, mixed>
     */
    private static function load(string $file): array
    {
        $path = base_path("tests/Fixtures/parlament/{$file}");

        if (! is_file($path)) {
            throw new RuntimeException("FakeParliament: fixture {$file} is missing");
        }

        return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }
}
