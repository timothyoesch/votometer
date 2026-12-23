<?php

namespace App\Filament\Resources\Workspaces\Pages;

use App\Filament\Resources\Workspaces\WorkspaceResource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use App\Workspaces\WorkspaceDeletion;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditWorkspace extends EditRecord
{
    protected static string $resource = WorkspaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // A deletion an owner asked for, undone within the seven days (D-111).
            Action::make('cancelDeletion')
                ->label(__('admin.workspaces.cancel_deletion'))
                ->color('warning')
                ->visible(fn (Workspace $record) => $record->isLocked())
                ->requiresConfirmation()
                ->modalDescription(__('admin.workspaces.cancel_deletion_description'))
                ->action(function (Workspace $record) {
                    /** @var User|null $admin */
                    $admin = auth()->user();
                    app(WorkspaceDeletion::class)->cancel($record, $admin);
                    Notification::make()->success()->title(__('admin.workspaces.deletion_cancelled'))->send();
                }),
            // Right away and for good, with its files (D-111).
            DeleteAction::make()
                ->modalDescription(__('admin.workspaces.delete_description'))
                ->using(function (Workspace $record) {
                    app(WorkspaceDeletion::class)->purge($record);

                    return true;
                }),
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
