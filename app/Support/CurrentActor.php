<?php

namespace App\Support;

use App\Contracts\Actor;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * Resolves who is acting in the current request, across all actor guards
 * (`web` for users; `guest` for invite-link guests from Phase 5 on).
 */
class CurrentActor
{
    public function __construct(private readonly AuthFactory $auth) {}

    public function get(): ?Actor
    {
        /** @var list<string> $guards */
        $guards = config('votometer.actor_guards', ['web']);

        foreach ($guards as $guard) {
            $user = $this->auth->guard($guard)->user();

            if ($user instanceof Actor) {
                return $user;
            }
        }

        return null;
    }
}
