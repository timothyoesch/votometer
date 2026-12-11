<?php

namespace App\Models\Concerns;

use App\Contracts\Actor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Attribute rows to an Actor (user or guest) via `{name}_type` / `{name}_id`
 * columns, created with the `$table->actor('updated_by')` Blueprint macro.
 *
 * Define a relation per column, e.g.:
 *     public function updatedBy(): MorphTo { return $this->actorRelation('updated_by'); }
 *
 * @mixin Model
 */
trait HasActors
{
    /**
     * @return MorphTo<Model, $this>
     */
    protected function actorRelation(string $name): MorphTo
    {
        // The relation name must match the method name (updatedBy for updated_by).
        return $this->morphTo(Str::camel($name), "{$name}_type", "{$name}_id");
    }

    public function setActor(string $name, ?Actor $actor): static
    {
        $this->setAttribute("{$name}_type", $actor?->actorType());
        $this->setAttribute("{$name}_id", $actor?->actorKey());

        return $this;
    }

    public function actorIs(string $name, Actor $actor): bool
    {
        return $this->getAttribute("{$name}_type") === $actor->actorType()
            && (string) $this->getAttribute("{$name}_id") === $actor->actorKey();
    }
}
