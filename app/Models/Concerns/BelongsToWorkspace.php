<?php

namespace App\Models\Concerns;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * For every model that holds workspace data (affairs, votes, comments, …).
 *
 * - Adds WorkspaceScope (queries only see the current workspace).
 * - Fills `workspace_id` from the current workspace on create, and refuses to
 *   create a row without one.
 *
 * @mixin Model
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope(new WorkspaceScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('workspace_id') === null) {
                $model->setAttribute('workspace_id', app(CurrentWorkspace::class)->id());
            }

            if ($model->getAttribute('workspace_id') === null) {
                throw new LogicException(sprintf('%s needs a workspace_id.', $model::class));
            }
        });
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function belongsToWorkspace(Workspace|string $workspace): bool
    {
        $id = $workspace instanceof Workspace ? $workspace->getKey() : $workspace;

        return $this->getAttribute('workspace_id') === $id;
    }
}
