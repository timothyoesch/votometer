<?php

namespace App\Agreements;

use App\Models\AgreementAcceptance;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;

/**
 * Who accepted which version (D-102).
 */
final class Acceptances
{
    public static function hasAccepted(User $user, Agreement $agreement): bool
    {
        return self::acceptedAt($user, $agreement) !== null;
    }

    /** When the user accepted the current version, if at all. */
    public static function acceptedAt(User $user, Agreement $agreement): ?CarbonImmutable
    {
        return AgreementAcceptance::query()
            ->where('user_id', $user->id)
            ->where('agreement', $agreement)
            ->where('version', $agreement->version())
            ->first()?->accepted_at;
    }

    /** Whether the user accepted an older version (then «neue Fassung»). */
    public static function acceptedEarlier(User $user, Agreement $agreement): bool
    {
        return AgreementAcceptance::query()
            ->where('user_id', $user->id)
            ->where('agreement', $agreement)
            ->where('version', '<', $agreement->version())
            ->exists();
    }

    public static function accept(User $user, Agreement $agreement): void
    {
        $version = $agreement->version();
        $acceptance = AgreementAcceptance::query()->firstOrCreate(
            ['user_id' => $user->id, 'agreement' => $agreement, 'version' => $version],
            ['accepted_at' => now()],
        );

        if ($acceptance->wasRecentlyCreated) {
            Audit::log('agreement.accepted', $user, ['agreement' => $agreement->value, 'version' => $version], $user);
        }
    }
}
