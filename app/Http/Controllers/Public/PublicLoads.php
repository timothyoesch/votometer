<?php

namespace App\Http\Controllers\Public;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits what public visitors may load from the parliament sources (D-109):
 * per address and for everyone together, so the sources aren't flooded.
 */
final class PublicLoads
{
    public const int PER_ADDRESS = 20;

    public const int OVERALL = 300;

    public static function allow(Request $request): bool
    {
        $mine = 'public-load:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($mine, self::PER_ADDRESS) || RateLimiter::tooManyAttempts('public-load:all', self::OVERALL)) {
            return false;
        }

        RateLimiter::hit($mine, 60);
        RateLimiter::hit('public-load:all', 60);

        return true;
    }

    /**
     * Title, description and address for search engines and link previews.
     *
     * @return array{title: string, description: string, url: string}
     */
    public static function meta(string $title, string $description, string $url): array
    {
        return ['title' => $title, 'description' => mb_strimwidth(trim(strip_tags($description)), 0, 200, '…'), 'url' => $url];
    }
}
