<?php

namespace App\Parliament;

use App\Models\Parliament\ParliamentSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Whether the Federal Assembly is in session on a day (D-094): a session
 * from OData `Session` or from the dates in the config. OData lists a
 * session only once it has begun, so the config carries the published
 * dates of the coming ones.
 */
class SessionCalendar
{
    public function isSessionDay(?CarbonInterface $day = null): bool
    {
        $date = CarbonImmutable::parse($day ?? now())->setTimezone('Europe/Zurich')->toDateString();

        foreach ((array) config('votometer.parliament.session_dates', []) as [$start, $end]) {
            if ($date >= $start && $date <= $end) {
                return true;
            }
        }

        return ParliamentSession::query()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->exists();
    }
}
