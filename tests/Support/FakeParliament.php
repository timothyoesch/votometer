<?php

namespace Tests\Support;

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
    ];

    /** Affair entities: fixture prefix, e.g. business-21.426-de.json. */
    private const AFFAIR_FILES = [
        'Business' => 'business',
        'Bill' => 'bills',
        'RelatedBusiness' => 'related-business',
        'Rapporteur' => 'rapporteurs',
    ];

    /** Affairs with fixtures: Business.ID => short number. */
    private const AFFAIRS = [20210426 => '21.426'];

    /** @var array<string, Closure(array<string, mixed>): array<string, mixed>> */
    private array $transforms = [];

    /** @var array<string, PromiseInterface> */
    private array $responses = [];

    /** @var (Closure(string): PromiseInterface)|null */
    private ?Closure $portraits = null;

    /** @var list<string> */
    public array $requested = [];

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
    public function transform(string $entity, Closure $transform): self
    {
        $this->transforms[$entity] = $transform;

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
     * Rows of a fixture, for assertions.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(string $file): array
    {
        $data = self::load($file)['d'];

        return array_is_list($data) ? $data : $data['results'];
    }

    private function handle(Request $request): PromiseInterface
    {
        $url = $request->url();
        $this->requested[] = $url;

        if (str_starts_with($url, 'https://api.openparldata.ch/v1/persons/')) {
            return $this->responses['OpenParlData'] ?? Http::response(json_decode(
                (string) file_get_contents(base_path('tests/Fixtures/openparldata/persons-active-che.json')), true,
            ));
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

        if (isset(self::AFFAIR_FILES[$entity])) {
            $body = $this->affairBody($entity, $filter, $language);
        } elseif (isset(self::FILES[$entity])) {
            $body = self::load(self::FILES[$entity].'-'.$language.'.json');
        } else {
            throw new RuntimeException("FakeParliament: no fixture for entity {$entity}");
        }

        if (isset($this->transforms[$entity])) {
            $body = ($this->transforms[$entity])($body);
        }

        return Http::response($body);
    }

    /**
     * Fixture of an affair entity, found by short number or Business.ID in the
     * filter; an empty result for affairs without fixtures (like the real API).
     *
     * @return array<string, mixed>
     */
    private function affairBody(string $entity, string $filter, string $language): array
    {
        $shortNumber = null;

        if (preg_match("/BusinessShortNumber eq '([^']+)'/", $filter, $match) === 1) {
            $shortNumber = $match[1];
        } elseif (preg_match('/BusinessNumber eq (\d+)/', $filter, $match) === 1) {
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
