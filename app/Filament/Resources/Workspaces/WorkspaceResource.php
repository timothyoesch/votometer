<?php

namespace App\Filament\Resources\Workspaces;

use App\Filament\Resources\Workspaces\Pages\CreateWorkspace;
use App\Filament\Resources\Workspaces\Pages\EditWorkspace;
use App\Filament\Resources\Workspaces\Pages\ListWorkspaces;
use App\Filament\Resources\Workspaces\RelationManagers\MembersRelationManager;
use App\Models\User;
use App\Models\Workspace;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Super admins manage workspaces and their members here. They don't see any
 * workspace content: that stays visible to members only.
 */
class WorkspaceResource extends Resource
{
    protected static ?string $model = Workspace::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('admin.workspaces.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.workspaces.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.workspaces.fields.name'))
                    ->required()
                    ->maxLength(100),
                TextInput::make('slug')
                    ->label(__('admin.workspaces.fields.slug'))
                    ->helperText(__('admin.workspaces.fields.slug_help'))
                    ->disabled()
                    ->dehydrated(false)
                    ->visibleOn('edit'),
                Select::make('owner_id')
                    ->label(__('admin.workspaces.fields.first_owner'))
                    ->helperText(__('admin.workspaces.fields.first_owner_help'))
                    ->options(fn (): array => User::query()->whereNull('deactivated_at')->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required()
                    ->visibleOn('create'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.workspaces.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label(__('admin.workspaces.fields.slug')),
                TextColumn::make('members_count')
                    ->label(__('admin.workspaces.fields.members_count'))
                    ->counts('members'),
                TextColumn::make('created_at')
                    ->label(__('admin.workspaces.fields.created_at'))
                    ->date('d.m.Y')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            MembersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkspaces::route('/'),
            'create' => CreateWorkspace::route('/create'),
            'edit' => EditWorkspace::route('/{record}/edit'),
        ];
    }
}
