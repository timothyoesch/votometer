<?php

use App\Models\Scenario;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Every channel checks membership of the record's workspace (PLAN.md §8).
 * The auth route runs outside a workspace, so the workspace scope is not
 * active here; the policy checks the scenario's own workspace.
 * Phase 5 adds the "guest" guard for invite-link guests.
 */

// Assessment changes of one scenario.
Broadcast::channel('scenario.{scenario}', function (User $user, string $scenario) {
    $model = Scenario::query()->find($scenario);

    return $model !== null && $user->can('view', $model);
}, ['guards' => ['web']]);

// Who is looking at the scenario right now.
Broadcast::channel('scenario-presence.{scenario}', function (User $user, string $scenario) {
    $model = Scenario::query()->find($scenario);

    if ($model === null || ! $user->can('view', $model)) {
        return false;
    }

    return ['id' => "user:{$user->id}", 'name' => $user->name];
}, ['guards' => ['web']]);
