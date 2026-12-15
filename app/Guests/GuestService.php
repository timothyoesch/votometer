<?php

namespace App\Guests;

use App\Enums\WorkspaceRole;
use App\Events\GuestAccessEnded;
use App\Models\Affair;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Invite links and guests (PLAN.md §7.4): create and revoke links, join,
 * ban and unban, claim. Every step is in the audit log.
 */
class GuestService
{
    /**
     * @return array{link: InviteLink, token: string} the token is only available here
     */
    public function createLink(Affair $affair, User $by, string $label, WorkspaceRole $role, ?int $maxUses, ?CarbonImmutable $expiresAt): array
    {
        $token = InviteLink::newToken();

        $link = new InviteLink(['label' => $label, 'role' => $role, 'max_uses' => $maxUses, 'expires_at' => $expiresAt]);
        $link->workspace_id = $affair->workspace_id;
        $link->affair_id = $affair->id;
        $link->token_hash = InviteLink::hashToken($token);
        $link->created_by = $by->id;
        $link->save();

        Audit::log('invite_link.created', $link, ['affair_id' => $affair->id, 'label' => $label, 'role' => $role->value, 'max_uses' => $maxUses], $by);

        return ['link' => $link, 'token' => $token];
    }

    /**
     * Also ends access for everyone who joined through the link (D-072).
     */
    public function revoke(InviteLink $link, User $by): void
    {
        if ($link->isRevoked()) {
            return;
        }

        $link->revoked_at = CarbonImmutable::now();
        $link->save();
        Audit::log('invite_link.revoked', $link, ['affair_id' => $link->affair_id, 'label' => $link->label], $by);

        foreach ($link->guests()->pluck('id') as $guestId) {
            $this->notifyEnded($guestId);
        }
    }

    /**
     * Joins the link's affair. The same browser stays the same guest: a
     * second link to the same affair moves them to that link (and its role).
     *
     * @param  string  $sessionToken  the browser's cookie token
     */
    public function join(InviteLink $link, string $name, string $sessionToken): Guest
    {
        return DB::transaction(function () use ($link, $name, $sessionToken) {
            $hash = InviteLink::hashToken($sessionToken);
            $guest = Guest::query()->where('session_token_hash', $hash)->where('affair_id', $link->affair_id)->lockForUpdate()->first();

            if ($guest?->banned_at !== null) {
                throw ValidationException::withMessages(['name' => __('guests.invalid')]);
            }

            // Already in through this link: not another use.
            if ($guest !== null && $guest->invite_link_id === $link->id && $guest->isActive()) {
                return $guest;
            }

            $this->takeSeat($link);

            $guest ??= new Guest;
            $guest->workspace_id = $link->workspace_id;
            $guest->affair_id = $link->affair_id;
            $guest->invite_link_id = $link->id;
            $guest->session_token_hash = $hash;
            $guest->display_name = $name;
            $guest->last_seen_at = CarbonImmutable::now();
            $guest->save();
            $guest->setRelation('inviteLink', $link);

            Audit::log('guest.joined', $guest, ['affair_id' => $link->affair_id, 'invite_link_id' => $link->id, 'name' => $name], $guest);

            return $guest;
        });
    }

    public function ban(Guest $guest, User $by): void
    {
        if ($guest->banned_at !== null) {
            return;
        }

        $guest->banned_at = CarbonImmutable::now();
        $guest->banned_by = $by->id;
        $guest->save();
        Audit::log('guest.banned', $guest, ['affair_id' => $guest->affair_id, 'name' => $guest->display_name], $by);
        $this->notifyEnded($guest->id);
    }

    public function unban(Guest $guest, User $by): void
    {
        if ($guest->banned_at === null) {
            return;
        }

        $guest->banned_at = null;
        $guest->banned_by = null;
        $guest->save();
        Audit::log('guest.unbanned', $guest, ['affair_id' => $guest->affair_id, 'name' => $guest->display_name], $by);
    }

    /**
     * Someone signed in who was a guest in this browser before: what they did
     * as a guest in their own workspaces becomes theirs. Gives no new access;
     * elsewhere they stay a guest (D-073).
     */
    public function claim(User $user, string $sessionToken): int
    {
        $guests = Guest::query()->active()
            ->where('session_token_hash', InviteLink::hashToken($sessionToken))
            ->whereIn('workspace_id', $user->workspaces()->pluck('workspaces.id'))
            ->get();

        foreach ($guests as $guest) {
            DB::transaction(function () use ($guest, $user) {
                // Only the attribution changes, so no model events or timestamps.
                foreach (['assessments' => 'updated_by', 'assessment_events' => 'actor', 'comments' => 'author'] as $table => $column) {
                    DB::table($table)
                        ->where('workspace_id', $guest->workspace_id)
                        ->where("{$column}_type", $guest->actorType())
                        ->where("{$column}_id", $guest->actorKey())
                        ->update(["{$column}_type" => $user->actorType(), "{$column}_id" => $user->actorKey()]);
                }

                DB::table('scenarios')->where('created_by_guest_id', $guest->id)
                    ->update(['created_by' => $user->id, 'created_by_guest_id' => null]);

                $guest->claimed_at = CarbonImmutable::now();
                $guest->claimed_by = $user->id;
                $guest->session_token_hash = null;
                $guest->save();

                Audit::log('guest.claimed', $guest, ['affair_id' => $guest->affair_id, 'name' => $guest->display_name], $user);
            });
        }

        return $guests->count();
    }

    /**
     * Counts one use. A single conditional UPDATE, so two people joining at
     * the same moment can't both take the last seat.
     */
    private function takeSeat(InviteLink $link): void
    {
        $taken = InviteLink::query()
            ->whereKey($link->id)
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('use_count', '<', 'max_uses'))
            ->increment('use_count');

        if ($taken === 0) {
            throw ValidationException::withMessages(['name' => __('guests.invalid')]);
        }
    }

    /**
     * Open pages leave at once. The access is already gone, so a failed
     * broadcast must not fail the request.
     */
    private function notifyEnded(string $guestId): void
    {
        try {
            broadcast(new GuestAccessEnded($guestId));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
