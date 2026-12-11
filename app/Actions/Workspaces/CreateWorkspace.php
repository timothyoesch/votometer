<?php

namespace App\Actions\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

class CreateWorkspace
{
    public function handle(User $creator, string $name): Workspace
    {
        return DB::transaction(function () use ($creator, $name): Workspace {
            $workspace = Workspace::query()->create([
                'name' => trim($name),
                'created_by' => $creator->id,
            ]);

            $workspace->addMember($creator, WorkspaceRole::Owner);

            Audit::log('workspace.created', $workspace, ['name' => $workspace->name], $creator);

            return $workspace;
        });
    }
}
