<?php

namespace App\Filament\Resources\People\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ParlGroupMembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'parlGroupMemberships';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('parliament.memberships.parl_group');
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
                TextColumn::make('parlGroup.name_de')->label(__('parliament.people.fields.parl_group')),
                TextColumn::make('function')->label(__('parliament.memberships.fields.function')),
                TextColumn::make('start_date')->label(__('parliament.memberships.fields.start_date'))->date('d.m.Y')->sortable(),
                TextColumn::make('end_date')->label(__('parliament.memberships.fields.end_date'))->date('d.m.Y')->placeholder('–'),
            ]);
    }
}
