<?php

namespace App\Filament\Resources\People\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CommitteeMembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'committeeMemberships';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('parliament.memberships.committee');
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
                TextColumn::make('committee.name_de')->label(__('parliament.memberships.fields.committee'))->wrap(),
                TextColumn::make('function')->label(__('parliament.memberships.fields.function')),
                TextColumn::make('start_date')->label(__('parliament.memberships.fields.start_date'))->date('d.m.Y')->sortable(),
                TextColumn::make('end_date')->label(__('parliament.memberships.fields.end_date'))->date('d.m.Y')->placeholder('–'),
            ]);
    }
}
