<?php

return [

    /*
    | Workspace owners and super admins must confirm two-factor authentication
    | before they can use the app or the admin panel (PLAN.md §8).
    */
    'require_two_factor' => (bool) env('VOTOMETER_REQUIRE_2FA', true),

    /*
    | Auth guards whose users count as actors (see App\Contracts\Actor).
    | Phase 5 adds the "guest" guard for invite-link guests.
    */
    'actor_guards' => ['web'],

];
