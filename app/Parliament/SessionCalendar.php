<?php

namespace App\Parliament;

use App\Models\Parliament\ParliamentSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Whether the Federal Assembly is in session on a day (D-094, D-096): a
 * session from OData `Session`, or one a super admin entered. OData lists a
 * session only once it has begun, so the coming ones are entered by hand.
 */
class SessionCalendar
{
    public function isSessionDay(?CarbonInterface $day = null): bool
    {
        $date = CarbonImmutable::parse($day ?? now())->setTimezone('Europe/Zurich')->toDateString();

        return ParliamentSession::query()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->exists();
    }
}
