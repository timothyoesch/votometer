<?php

namespace App\Parliament\Import;

use App\Enums\Council;
use App\Models\Parliament\OfficialAffair;
use App\Models\Vote;
use App\Parliament\ODataClient;
use App\Parliament\OpenParlDataClient;
use Illuminate\Support\Facades\Cache;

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
     * The likeliest first: same bill, then closest to the planned date;
     * without a date the newest.
     *
     * @return list<OfficialVoteCandidate>
     *
     * @throws \RuntimeException when the source can't be reached
     */
    public function forVote(Vote $vote): array
    {
        $affair = $vote->affair->officialAffair;

        if ($affair === null) {
            return [];
        }

        $bill = $vote->officialBill?->bill_number;
        $planned = $vote->planned_date?->startOfDay()->getTimestamp();

        $rank = function (OfficialVoteCandidate $c) use ($bill, $planned): array {
            $time = $c->votedAt?->getTimestamp() ?? 0;

            return [
                $bill !== null && $c->billNumber !== $bill ? 1 : 0,
                $planned === null ? 0 : abs($c->votedAt?->startOfDay()->getTimestamp() - $planned),
                -$time,
            ];
        };

        $candidates = $this->candidates($affair, $vote->council);
        usort($candidates, fn ($a, $b) => $rank($a) <=> $rank($b));

        return $candidates;
    }

    /**
     * @return list<OfficialVoteCandidate>
     */
    private function candidates(OfficialAffair $affair, Council $council): array
    {
        $key = "official-votes:{$council->value}:{$affair->parl_business_id}";

        /** @var list<array<string, mixed>>|null $rows */
        $rows = Cache::get($key);

        if ($rows === null) {
            $rows = $council === Council::NR ? $this->nationalCouncil($affair) : $this->councilOfStates($affair);

            // An empty list is not kept: the result may appear any minute.
            if ($rows !== []) {
                Cache::put($key, $rows, self::CACHE_SECONDS);
            }
        }

        return array_map($council === Council::NR ? OfficialVoteCandidate::fromOData(...) : OfficialVoteCandidate::fromOpenParlData(...), $rows);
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
