<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Enums\Council;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CouncilMembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'councilMemberships';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('parliament.memberships.council');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('start_date', 'desc')
            ->columns([
                TextColumn::make('council')->label(__('parliament.people.fields.council'))->badge()
                    ->formatStateUsing(fn (Council $state) => $state->value),
                TextColumn::make('canton.abbreviation')->label(__('parliament.people.fields.canton')),
                TextColumn::make('seat_number')->label(__('parliament.people.fields.seat')),
                TextColumn::make('start_date')->label(__('parliament.memberships.fields.start_date'))->date('d.m.Y')->sortable(),
                TextColumn::make('end_date')->label(__('parliament.memberships.fields.end_date'))->date('d.m.Y')->placeholder('–'),
            ]);
    }
}
