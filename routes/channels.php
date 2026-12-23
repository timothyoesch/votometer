<?php

use App\Contracts\Actor;
use App\Guests\GuestSession;
use App\Models\Guest;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/*
 * Every channel checks the record's own workspace (PLAN.md §8). The auth route
 * runs outside a workspace, so the workspace scope is not active here; the
 * policies check the scenario's workspace, or the guest's affair (D-074).
 *
 * The «guest» guard only lets requests without a login through to the
 * callbacks; they look the guest up themselves, because the affair is in the
 * channel name.
 */

// Assessment changes of one scenario (members; guests have their own channel).
Broadcast::channel('scenario.{scenario}', function (Actor $actor, string $scenario) {
    $model = Str::isUuid($scenario) ? Scenario::query()->find($scenario) : null;

    return $model !== null && $actor instanceof User && $actor->can('view', $model);
}, ['guards' => ['web']]);

// Who is looking at the scenario right now: members and guests.
Broadcast::channel('scenario-presence.{scenario}', function (Actor $actor, string $scenario) {
    $model = Str::isUuid($scenario) ? Scenario::query()->find($scenario) : null;

    if ($model === null) {
        return false;
    }

    // Someone signed in elsewhere can still be a guest here.
    $candidates = [$actor instanceof User ? $actor : null, GuestSession::find(request(), $model->vote->affair_id)];

    foreach ($candidates as $candidate) {
        if ($candidate !== null && Gate::forUser($candidate)->allows('view', $model)) {
            return ['id' => $candidate->actorType().':'.$candidate->actorKey(), 'name' => $candidate->actorName()];
        }
    }

    return false;
}, ['guards' => ['web', 'guest']]);

// The bell of one user (D-107): only that something arrived.
Broadcast::channel('App.Models.User.{id}', function (Actor $actor, string $id) {
    return $actor instanceof User && (string) $actor->id === $id;
}, ['guards' => ['web']]);

// One guest: assessment changes in their affair, and the end of their access.
Broadcast::channel('guest.{guest}', function (Actor $actor, string $guest) {
    $model = Str::isUuid($guest) ? Guest::query()->find($guest) : null;
    $own = $model === null ? null : GuestSession::find(request(), $model->affair_id);

    return $own !== null && $own->id === $guest && $own->isActive();
}, ['guards' => ['web', 'guest']]);
