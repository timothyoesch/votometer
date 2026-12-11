<?php

namespace App\Models\Scopes;

use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits workspace data to the workspace of the current request.
 *
 * Outside a workspace request (console, queue, Filament) there is no current
 * workspace and the scope does nothing; that code must filter explicitly.
 * Policies check the workspace on every model as a second line of defence.
 *
 * @implements Scope<Model>
 */
class WorkspaceScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $workspaceId = app(CurrentWorkspace::class)->id();

        if ($workspaceId !== null) {
            $builder->where($model->qualifyColumn('workspace_id'), $workspaceId);
        }
    }
}
