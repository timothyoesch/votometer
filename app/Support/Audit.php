<?php

namespace App\Support;

use App\Committees\CommitteeVisibility;
use Illuminate\Database\Eloquent\Model;

/**
 * Audit log for security-relevant actions (PLAN.md §8): role changes, invites,
 * bans, locks, verifications, exports, deletions, admin changes.
 *
 * Stored in the `audit` log of spatie/laravel-activitylog. The causer defaults
 * to the signed-in user; console commands pass `['via' => 'cli']`.
 */
class Audit
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public static function log(string $event, ?Model $subject = null, array $properties = [], ?Model $causer = null): void
    {
        // Kommission content: IDs only, never titles or names (rule 2, D-103).
        if (CommitteeVisibility::isCommitteeContent($subject)) {
            $properties = array_filter(
                $properties,
                fn (mixed $value, string $key) => $key === 'via' || str_ends_with($key, '_id') || str_ends_with($key, '_ids'),
                ARRAY_FILTER_USE_BOTH,
            );
        }

        $logger = activity('audit')
            ->event($event)
            ->withProperties(['via' => 'web', ...$properties]);

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        if ($causer !== null) {
            $logger->causedBy($causer);
        }

        $logger->log($event);
    }
}
