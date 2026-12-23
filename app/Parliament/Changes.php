<?php

namespace App\Parliament;

use App\Enums\OfficialChangeKind;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialChange;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the change log of the official data (D-094).
 */
final class Changes
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(
        OfficialAffair $affair,
        OfficialChangeKind $kind,
        ?array $old,
        ?array $new,
        ?CarbonInterface $occurredOn = null,
        ?Model $subject = null,
    ): OfficialChange {
        $change = new OfficialChange([
            'kind' => $kind,
            'old' => $old,
            'new' => $new,
            'occurred_on' => $occurredOn?->toDateString(),
            'detected_at' => now(),
        ]);
        $change->official_affair_id = $affair->id;

        if ($subject !== null) {
            $change->subject()->associate($subject);
        }

        $change->save();

        return $change;
    }
}
