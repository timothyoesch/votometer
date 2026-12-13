<?php

namespace App\Filament\Resources\ParlGroups;

use App\Filament\Concerns\ParliamentNavigation;
use App\Filament\Resources\ParlGroups\Pages\ManageParlGroups;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\ParlGroup;
use App\Models\Parliament\ParlGroupMembership;
use App\Support\Audit;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Parl groups come from the sync; admins can only override the colour (D-020).
 */
class ParlGroupResource extends Resource
{
    use ParliamentNavigation;

    protected static ?string $model = ParlGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('parliament.parl_groups.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('parliament.parl_groups.plural');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            ColorPicker::make('color_override')
                ->label(__('parliament.parl_groups.fields.color_override'))
                ->helperText(__('parliament.parl_groups.fields.color_override_help'))
                ->regex('/^#[0-9A-Fa-f]{6}$/')
                ->dehydrateStateUsing(fn (?string $state) => $state === null || $state === '' ? null : strtoupper($state)),
        ]);
    }

    public static function table(Table $table): Table
    {
        $today = CarbonImmutable::today()->toDateString();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'memberships as members_today' => function (Builder $q) use ($today) {
                    ParlGroupMembership::whereActiveOn($q, $today);
                    $q->whereHas('person.councilMemberships', fn (Builder $m) => CouncilMembership::whereActiveOn($m, $today));
                },
            ]))
            ->defaultSort('active', 'desc')
            ->columns([
                ColorColumn::make('color')->label(__('parliament.parl_groups.fields.color')),
                TextColumn::make('abbreviation')->label(__('parliament.parl_groups.fields.abbreviation'))->sortable(),
                TextColumn::make('name_de')->label(__('parliament.parl_groups.fields.name'))->searchable(),
                TextColumn::make('name_fr')->label(__('parliament.parl_groups.fields.name_fr'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('members_today')->label(__('parliament.parl_groups.fields.members_today')),
                IconColumn::make('active')->label(__('parliament.parl_groups.fields.active'))->boolean(),
            ])
            ->filters([
                TernaryFilter::make('active')->label(__('parliament.parl_groups.fields.active'))->default(true),
            ])
            ->recordActions([
                EditAction::make()->after(fn (ParlGroup $record) => Audit::log('parl_group.color_changed', $record, [
                    'color_override' => $record->color_override,
                    'via' => 'admin',
                ])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageParlGroups::route('/')];
    }
}
