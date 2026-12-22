<?php

namespace App\Parliament\Import;

use App\Enums\Council;
use App\Models\Parliament\OfficialAffair;
use App\Models\Vote;
use App\Parliament\ODataClient;
use App\Parliament\OpenParlDataClient;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Official votes on an affair in one council: NR from OData, SR from
 * OpenParlData (D-014).
 */
class OfficialVoteFinder
{
    /** One dialog needs the list twice: to choose and to link. */
    private const CACHE_SECONDS = 300;

    public function __construct(
        private readonly ODataClient $odata,
        private readonly OpenParlDataClient $openParlData,
    ) {}

    /**
     * All votes of the council on the affair, the newest first. For a vote,
     * the likeliest first: same bill, then closest to the planned date.
     *
     * @return list<OfficialVoteCandidate>
     *
     * @throws RuntimeException when the source can't be reached
     */
    public function forAffair(OfficialAffair $affair, Council $council, ?Vote $for = null): array
    {
        $bill = $for?->officialBill?->bill_number;
        $planned = $for?->planned_date?->startOfDay()->getTimestamp();

        $rank = function (OfficialVoteCandidate $c) use ($bill, $planned): array {
            $time = $c->votedAt?->getTimestamp() ?? 0;

            return [
                $bill !== null && $c->billNumber !== $bill ? 1 : 0,
                $planned === null ? 0 : abs($c->votedAt?->startOfDay()->getTimestamp() - $planned),
                -$time,
            ];
        };

        $candidates = $this->candidates($affair, $council);
        usort($candidates, fn ($a, $b) => $rank($a) <=> $rank($b));

        return $candidates;
    }

    /**
     * Votes of the affair with this number. The councils count separately, so
     * there can be one in each (D-083).
     *
     * @return list<OfficialVoteCandidate>
     *
     * @throws RuntimeException when nothing was found, but a source couldn't be reached
     */
    public function byNumber(OfficialAffair $affair, string $number, ?Council $council = null): array
    {
        $found = [];
        $failure = null;

        foreach ($council === null ? Council::cases() : [$council] as $in) {
            $matching = fn (bool $fresh) => array_filter($this->candidates($affair, $in, $fresh), fn (OfficialVoteCandidate $c) => $c->registrationNumber === $number);

            try {
                // The vote may be newer than a stored list: then ask again.
                $stored = $this->isStored($affair, $in);
                $matches = $matching(false);
                $found = [...$found, ...($matches === [] && $stored ? $matching(true) : $matches)];
            } catch (RuntimeException $e) {
                $failure = $e;
            }
        }

        if ($found === [] && $failure !== null) {
            throw $failure;
        }

        return $found;
    }

    /**
     * National Council votes with this number, of any affair (D-095). The
     * numbers start again with each legislature, so there can be several;
     * the newest first. The Council of States can't be searched this way.
     *
     * @return list<OfficialVoteCandidate>
     *
     * @throws RuntimeException when the source can't be reached
     */
    public function nationalCouncilByNumber(string $number): array
    {
        if (preg_match('/^\d+$/', $number) !== 1) {
            return [];
        }

        $candidates = array_map(
            OfficialVoteCandidate::fromOData(...),
            array_values($this->odata->rowsIn('Vote', 'DE', "RegistrationNumber eq {$number}")->all()),
        );
        usort($candidates, fn ($a, $b) => ($b->votedAt?->getTimestamp() ?? 0) <=> ($a->votedAt?->getTimestamp() ?? 0));

        return $candidates;
    }

    /**
     * @return list<OfficialVoteCandidate>
     */
    private function candidates(OfficialAffair $affair, Council $council, bool $fresh = false): array
    {
        $key = $this->key($affair, $council);

        /** @var list<array<string, mixed>>|null $rows */
        $rows = $fresh ? null : Cache::get($key);

        if ($rows === null) {
            $rows = $council === Council::NR ? $this->nationalCouncil($affair) : $this->councilOfStates($affair);

            // An empty list is not kept: the result may appear any minute.
            if ($rows !== []) {
                Cache::put($key, $rows, self::CACHE_SECONDS);
            }
        }

        return array_map($council === Council::NR ? OfficialVoteCandidate::fromOData(...) : OfficialVoteCandidate::fromOpenParlData(...), $rows);
    }

    private function isStored(OfficialAffair $affair, Council $council): bool
    {
        return Cache::has($this->key($affair, $council));
    }

    private function key(OfficialAffair $affair, Council $council): string
    {
        return "official-votes:{$council->value}:{$affair->parl_business_id}";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function nationalCouncil(OfficialAffair $affair): array
    {
        return array_values($this->odata->rowsIn('Vote', 'DE', "BusinessNumber eq {$affair->parl_business_id}")->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function councilOfStates(OfficialAffair $affair): array
    {
        $id = $this->openParlData->federalAffairId($affair->parl_business_id);

        return $id === null ? [] : array_values($this->openParlData->votingsOfAffair($id)
            ->filter(fn (array $row) => ($row['group_external_id'] ?? null) === 'Council_2')->all());
    }
}
