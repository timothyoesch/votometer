<?php

namespace App\Guests;

use App\Models\Affair;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Scenario;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The cookie that recognises a guest: a random token per browser, encrypted
 * by Laravel, httpOnly; the database only has its hash. One browser can be a
 * guest in several affairs.
 */
class GuestSession
{
    public const COOKIE = 'votometer_guest';

    /** Browsers cap cookies at 400 days. */
    private const MINUTES = 400 * 24 * 60;

    public static function token(Request $request): ?string
    {
        $token = $request->cookie(self::COOKIE);

        return is_string($token) && strlen($token) === 48 ? $token : null;
    }

    public static function cookie(Request $request, string $token): Cookie
    {
        return cookie(self::COOKIE, $token, self::MINUTES, '/', null, $request->isSecure(), true, false, 'lax');
    }

    /**
     * The affair a request is about: from the URL, or for channel
     * authorisation from the channel name.
     */
    public static function affairIdOf(Request $request): ?string
    {
        $affair = $request->route('affair');
        if ($affair instanceof Affair) {
            return $affair->id;
        }

        $channel = $request->input('channel_name');
        if (! is_string($channel) || preg_match('/^(?:private-(guest)|presence-(?:scenario-presence))\.([0-9a-f-]{36})$/', $channel, $match) !== 1 || ! Str::isUuid($match[2])) {
            return null;
        }

        return $match[1] === 'guest'
            ? Guest::query()->find($match[2])?->affair_id
            : Scenario::query()->find($match[2])?->vote->affair_id;
    }

    /**
     * The browser's guest in an affair, active or not.
     */
    public static function find(Request $request, ?string $affairId): ?Guest
    {
        $token = self::token($request);

        if ($token === null || $affairId === null) {
            return null;
        }

        return Guest::query()
            ->with('inviteLink')
            ->where('session_token_hash', InviteLink::hashToken($token))
            ->where('affair_id', $affairId)
            ->first();
    }
}
