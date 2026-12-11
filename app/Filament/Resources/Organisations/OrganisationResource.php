<?php

namespace App\Filament\Resources\Organisations;

use App\Enums\OrganisationKind;
use App\Filament\Resources\Organisations\Pages\ManageOrganisations;
use App\Models\Organisation;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrganisationResource extends Resource
{
    protected static ?string $model = Organisation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('admin.organisations.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.organisations.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.organisations.fields.name'))
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Select::make('kind')
                    ->label(__('admin.organisations.fields.kind'))
                    ->options(OrganisationKind::options())
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.organisations.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('kind')
                    ->label(__('admin.organisations.fields.kind'))
                    ->formatStateUsing(fn (OrganisationKind $state) => $state->label())
                    ->badge(),
                TextColumn::make('users_count')
                    ->label(__('admin.organisations.fields.users_count'))
                    ->counts('users'),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label(__('admin.organisations.fields.kind'))
                    ->options(OrganisationKind::options()),
            ])
            ->recordActions([
                EditAction::make(),
                // Users keep their account; their organisation label is removed.
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOrganisations::route('/'),
        ];
    }
}
