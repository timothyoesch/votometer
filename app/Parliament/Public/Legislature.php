<?php

namespace App\Parliament\Public;

use App\Parliament\ODataClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * The current legislature from OData `LegislativePeriod` (D-109), for the
 * public member pages. Cached for a day.
 */
class Legislature
{
    public function __construct(private readonly ODataClient $odata) {}

    /**
     * @return array{id: int, start: string}
     */
    public function current(): array
    {
        /** @var array{id: int, start: string} $period */
        $period = Cache::remember('public:legislature', 86400, function () {
            $today = CarbonImmutable::today();

            foreach ($this->odata->rowsIn('LegislativePeriod', 'DE') as $row) {
                $start = ODataClient::dateTime($row['StartDate'] ?? null);
                $end = ODataClient::dateTime($row['EndDate'] ?? null);

                if ($start !== null && $start->lte($today) && ($end === null || $end->gte($today))) {
                    return ['id' => (int) $row['ID'], 'start' => $start->toDateString()];
                }
            }

            throw new RuntimeException('No current legislative period in OData.');
        });

        return $period;
    }
}
