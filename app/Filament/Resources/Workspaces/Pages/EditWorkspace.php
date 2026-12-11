<?php

namespace App\Filament\Resources\Workspaces\Pages;

use App\Filament\Resources\Workspaces\WorkspaceResource;
use App\Models\Workspace;
use App\Support\Audit;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditWorkspace extends EditRecord
{
    protected static string $resource = WorkspaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription(__('admin.workspaces.delete_description'))
                ->after(fn (Workspace $record) => Audit::log('workspace.deleted', $record, ['name' => $record->name, 'via' => 'admin'])),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Workspace $record */
        $old = $record->name;
        $record->update(['name' => $data['name']]);

        if ($old !== $record->name) {
            Audit::log('workspace.renamed', $record, ['old' => $old, 'new' => $record->name, 'via' => 'admin']);
        }

        return $record;
    }
}
