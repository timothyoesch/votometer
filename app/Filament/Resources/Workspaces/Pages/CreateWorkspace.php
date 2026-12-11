<?php

namespace App\Filament\Resources\Workspaces\Pages;

use App\Actions\Workspaces\CreateWorkspace as CreateWorkspaceAction;
use App\Filament\Resources\Workspaces\WorkspaceResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateWorkspace extends CreateRecord
{
    protected static string $resource = WorkspaceResource::class;

    /**
     * The chosen user becomes the first owner (as if they had created it).
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $owner = User::query()->whereKey($data['owner_id'] ?? null)->firstOrFail();

        return app(CreateWorkspaceAction::class)->handle($owner, (string) $data['name']);
    }
}
