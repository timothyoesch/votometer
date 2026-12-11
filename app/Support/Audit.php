<?php

namespace App\Support;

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
