<?php

namespace App\Parliament\Public;

use App\Enums\Council;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialVote;
use App\Parliament\Import\AffairNotFoundException;
use App\Parliament\Import\OfficialAffairImporter;
use App\Parliament\Import\OfficialVoteCandidate;
use App\Parliament\Import\OfficialVoteFinder;
use App\Parliament\Import\OfficialVoteImporter;
use App\Parliament\ODataClient;
use App\Parliament\OpenParlDataClient;
use Illuminate\Support\Facades\Cache;

/**
 * Official Geschäfte and their results for the public pages (D-109). Any
 * Geschäft can be looked up and is loaded on demand, so a page says nothing
 * about what workspaces track. Only official tables, never workspace data.
 */
class PublicAffairs
{
    public const int RESULTS_SECONDS = 3600;

    public const string SHORT_NUMBER = '\d{2}\.\d{3,4}';

    public function __construct(
        private readonly OfficialAffairImporter $importer,
        private readonly OfficialVoteFinder $finder,
        private readonly OfficialVoteImporter $votes,
        private readonly ODataClient $odata,
        private readonly OpenParlDataClient $openParlData,
    ) {}

    public function stored(string $shortNumber): ?OfficialAffair
    {
        return OfficialAffair::query()->where('short_number', $shortNumber)->whereNotNull('synced_at')->first();
    }

    public function isStale(OfficialAffair $affair): bool
    {
        return $affair->synced_at === null || $affair->synced_at->lt(now()->subHours((int) config('votometer.parliament.reuse_hours')));
    }

    public function missing(string $shortNumber): bool
    {
        return Cache::has("public:affair-missing:{$shortNumber}");
    }

    /**
     * Imports (or reuses) the Geschäft and its list of results.
     */
    public function load(string $shortNumber): ?OfficialAffair
    {
        try {
            $affair = $this->importer->import($shortNumber);
        } catch (AffairNotFoundException) {
            Cache::put("public:affair-missing:{$shortNumber}", true, 3600);

            return null;
        }

        $this->loadResults($affair);

        return $affair;
    }

    /**
     * The results of both councils, newest first, or null if not loaded.
     *
     * @return list<array<string, mixed>>|null
     */
    public function results(OfficialAffair $affair): ?array
    {
        /** @var list<array<string, mixed>>|null $rows */
        $rows = Cache::get("public:affair-results:{$affair->parl_business_id}");

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function loadResults(OfficialAffair $affair): array
    {
        $rows = [];
        foreach ([Council::NR, Council::SR] as $council) {
            foreach ($this->finder->forAffair($affair, $council) as $candidate) {
                $key = VoteKey::fromSource($candidate->source, $candidate->sourceId);
                if ($key !== null) {
                    $rows[] = ['key' => (string) $key, ...$candidate->toArray()];
                }
            }
        }
        usort($rows, fn (array $a, array $b) => strcmp((string) $b['votedAt'], (string) $a['votedAt']));
        Cache::put("public:affair-results:{$affair->parl_business_id}", $rows, self::RESULTS_SECONDS);

        return $rows;
    }

    public function candidate(OfficialAffair $affair, VoteKey $key): ?OfficialVoteCandidate
    {
        foreach ($this->finder->forAffair($affair, $key->council) as $candidate) {
            if ($candidate->source === $key->source() && $candidate->sourceId === $key->sourceId()) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * A stored vote of this Geschäft with its votings.
     */
    public function storedVote(OfficialAffair $affair, VoteKey $key): ?OfficialVote
    {
        return OfficialVote::query()
            ->where('source', $key->source())->where('source_id', $key->sourceId())
            ->where('official_affair_id', $affair->id)
            ->whereNotNull('synced_at')
            ->whereHas('votings')
            ->first();
    }

    public function loadVote(OfficialAffair $affair, VoteKey $key): ?OfficialVote
    {
        $candidate = $this->candidate($affair, $key);

        return $candidate === null ? null : $this->votes->import($candidate, $affair);
    }

    /**
     * The Geschäft a vote belongs to, from the source (cached for a month).
     */
    public function shortNumberOf(VoteKey $key): ?string
    {
        /** @var string|null $number */
        $number = Cache::remember("public:vote-affair:{$key}", 2592000, function () use ($key) {
            if ($key->council === Council::NR) {
                $row = $this->odata->rows('Vote', "Language eq 'DE' and ID eq {$key->number}", ['$select' => 'BusinessShortNumber'])->first();

                return ODataClient::text($row['BusinessShortNumber'] ?? null);
            }

            $voting = $this->openParlData->voting($key->sourceId());

            return isset($voting['affair_id']) ? $this->openParlData->shortNumberOfAffair((int) $voting['affair_id']) : null;
        });

        return $number;
    }
}
