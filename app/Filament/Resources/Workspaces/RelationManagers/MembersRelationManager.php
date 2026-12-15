<?php

namespace App\Filament\Resources\Workspaces\RelationManagers;

use App\Actions\Workspaces\ChangeMemberRole;
use App\Actions\Workspaces\RemoveMember;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * All changes go through the same actions as in the app, so the "at least one
 * owner" rule and the audit log apply here too.
 */
class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.workspaces.members.title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.users.fields.name'))
                    ->searchable(),
                TextColumn::make('email')
                    ->label(__('admin.users.fields.email')),
                TextColumn::make('membership.role')
                    ->label(__('admin.workspaces.members.role'))
                    ->formatStateUsing(fn (WorkspaceRole $state) => $state->label())
                    ->badge(),
                TextColumn::make('membership.joined_at')
                    ->label(__('admin.workspaces.members.joined_at'))
                    ->date('d.m.Y'),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label(__('admin.workspaces.members.add'))
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['name', 'email'])
                    // Super admins can't add themselves: an owner has to invite them (D-027).
                    ->recordSelectOptionsQuery(fn (Builder $query): Builder => $query->whereKeyNot(auth()->id()))
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        Select::make('role')
                            ->label(__('admin.workspaces.members.role'))
                            ->options(WorkspaceRole::options())
                            ->default(WorkspaceRole::Editor->value)
                            ->required(),
                    ])
                    ->using(function (array $data): void {
                        /** @var Workspace $workspace */
                        $workspace = $this->getOwnerRecord();
                        $user = User::query()->whereKey($data['recordId'])->firstOrFail();
                        $role = WorkspaceRole::from($data['role']);
                        $workspace->addMember($user, $role);
                        Audit::log('workspace.member_added', $workspace, ['user_id' => $user->id, 'role' => $role->value, 'via' => 'admin']);
                    }),
            ])
            ->recordActions([
                Action::make('changeRole')
                    ->label(__('admin.workspaces.members.change_role'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->fillForm(fn (User $record): array => ['role' => $record->membership->role->value])
                    ->schema([
                        Select::make('role')
                            ->label(__('admin.workspaces.members.role'))
                            ->options(WorkspaceRole::options())
                            ->required(),
                    ])
                    ->action(function (User $record, array $data): void {
                        /** @var Workspace $workspace */
                        $workspace = $this->getOwnerRecord();
                        /** @var User $admin */
                        $admin = auth()->user();
                        $this->runGuarded(fn () => app(ChangeMemberRole::class)->handle($workspace, $record, WorkspaceRole::from($data['role']), $admin));
                    }),
                Action::make('remove')
                    ->label(__('admin.workspaces.members.remove'))
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(function (User $record): void {
                        /** @var Workspace $workspace */
                        $workspace = $this->getOwnerRecord();
                        /** @var User $admin */
                        $admin = auth()->user();
                        $this->runGuarded(fn () => app(RemoveMember::class)->handle($workspace, $record, $admin));
                    }),
            ]);
    }

    private function runGuarded(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }
}
