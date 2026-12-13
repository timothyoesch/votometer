<?php

namespace App\Filament\Resources\Topics;

use App\Filament\Concerns\ParliamentNavigation;
use App\Filament\Concerns\ReadOnlyResource;
use App\Filament\Resources\Topics\Pages\ManageTopics;
use App\Models\Parliament\Topic;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TopicResource extends Resource
{
    use ParliamentNavigation, ReadOnlyResource;

    protected static ?string $model = Topic::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('parliament.topics.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('parliament.topics.plural');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name_de')
            ->columns([
                TextColumn::make('name_de')->label(__('parliament.topics.fields.name_de'))->searchable()->sortable(),
                TextColumn::make('name_fr')->label(__('parliament.topics.fields.name_fr'))->searchable(),
                TextColumn::make('parl_tag_id')->label(__('parliament.topics.fields.parl_tag_id'))->sortable(),
                TextColumn::make('affairs_count')->label(__('parliament.topics.fields.affairs_count'))->counts('affairs'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTopics::route('/')];
    }
}
