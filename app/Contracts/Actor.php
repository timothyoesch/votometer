<?php

namespace App\Contracts;

/**
 * Someone who can act in the app: a registered user, or (from Phase 5) a guest
 * who joined one affair via an invite link.
 *
 * Policies type-hint this interface, and changes are attributed to an actor via
 * `{name}_type` / `{name}_id` columns (see HasActors and the `actor()` Blueprint macro).
 */
interface Actor
{
    /**
     * Morph alias, e.g. "user" or "guest".
     */
    public function actorType(): string;

    public function actorKey(): string;

    public function actorName(): string;
}
