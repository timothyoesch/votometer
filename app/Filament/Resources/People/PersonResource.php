<?php

namespace App\Filament\Resources\People;

use App\Enums\Council;
use App\Filament\Concerns\ParliamentNavigation;
use App\Filament\Concerns\ReadOnlyResource;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\CommitteeMembershipsRelationManager;
use App\Filament\Resources\People\RelationManagers\CouncilMembershipsRelationManager;
use App\Filament\Resources\People\RelationManagers\ParlGroupMembershipsRelationManager;
use App\Filament\Resources\People\RelationManagers\PartyMembershipsRelationManager;
use App\Filament\Resources\People\RelationManagers\SeatAssignmentsRelationManager;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\ParlGroup;
use App\Models\Parliament\ParlGroupMembership;
use App\Models\Parliament\Person;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PersonResource extends Resource
{
    use ParliamentNavigation, ReadOnlyResource;

    protected static ?string $model = Person::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $recordTitleAttribute = 'last_name';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('parliament.people.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('parliament.people.plural');
    }

    public static function portraitUrl(Person $person): ?string
    {
        return $person->portrait_path === null ? null : route('portraits.show', $person);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->schema([
                Grid::make(['default' => 1, 'md' => 4])->schema([
                    Grid::make(1)->columnSpan(1)->schema([
                        ImageEntry::make('portrait')
                            ->hiddenLabel()
                            ->state(fn (Person $record) => self::portraitUrl($record))
                            ->imageHeight(180)
                            ->placeholder(__('parliament.people.no_portrait')),
                        // D-019: credit with a link to the original file.
                        TextEntry::make('portrait_credit')
                            ->hiddenLabel()
                            ->state(__('parliament.people.portrait_credit', ['credit' => __('parliament.credit')]))
                            ->url(fn (Person $record) => $record->portrait_source_url, shouldOpenInNewTab: true)
                            ->size('xs')
                            ->color('gray')
                            ->visible(fn (Person $record) => $record->portrait_path !== null),
                    ]),
                    Grid::make(['default' => 1, 'md' => 3])->columnSpan(3)->schema([
                        TextEntry::make('full_name')->label(__('parliament.people.fields.name')),
                        TextEntry::make('person_number')->label(__('parliament.people.fields.person_number')),
                        TextEntry::make('currentCouncilMembership.council')
                            ->label(__('parliament.people.fields.council'))
                            ->formatStateUsing(fn (Council $state) => $state->label())
                            ->placeholder('–'),
                        TextEntry::make('currentCouncilMembership.canton.name_de')
                            ->label(__('parliament.people.fields.canton'))
                            ->placeholder('–'),
                        TextEntry::make('currentParlGroupMembership.parlGroup.name_de')
                            ->label(__('parliament.people.fields.parl_group'))
                            ->placeholder('–'),
                        TextEntry::make('currentPartyMembership.party.name_de')
                            ->label(__('parliament.people.fields.party'))
                            ->placeholder('–'),
                        TextEntry::make('currentCouncilMembership.seat_number')
                            ->label(__('parliament.people.fields.seat'))
                            ->placeholder('–'),
                        TextEntry::make('gender')
                            ->label(__('parliament.people.fields.gender'))
                            ->formatStateUsing(fn (string $state) => __("parliament.people.genders.{$state}"))
                            ->placeholder('–'),
                        TextEntry::make('language')
                            ->label(__('parliament.people.fields.language'))
                            ->formatStateUsing(fn (string $state, Person $record) => __("parliament.people.languages.{$state}")
                                .($record->language_source ? ' ('.__("parliament.people.language_sources.{$record->language_source}").')' : ''))
                            ->placeholder('–'),
                        TextEntry::make('birth_date')
                            ->label(__('parliament.people.fields.birth_date'))
                            ->date('d.m.Y')
                            ->placeholder('–'),
                        TextEntry::make('synced_at')
                            ->label(__('parliament.people.fields.synced_at'))
                            ->dateTime('d.m.Y H:i')
                            ->placeholder('–'),
                    ]),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'currentCouncilMembership.canton',
                'currentParlGroupMembership.parlGroup',
                'currentPartyMembership.party',
            ]))
            ->defaultSort('last_name')
            ->columns([
                ImageColumn::make('portrait')
                    ->label(__('parliament.people.fields.portrait'))
                    ->state(fn (Person $record) => self::portraitUrl($record))
                    ->circular()
                    ->imageSize(32),
                TextColumn::make('last_name')
                    ->label(__('parliament.people.fields.name'))
                    ->formatStateUsing(fn (Person $record) => "{$record->last_name} {$record->first_name}")
                    ->searchable(['last_name', 'first_name'])
                    ->sortable(),
                TextColumn::make('currentCouncilMembership.council')
                    ->label(__('parliament.people.fields.council'))
                    ->badge()
                    ->formatStateUsing(fn (Council $state) => $state->value),
                TextColumn::make('currentCouncilMembership.canton.abbreviation')
                    ->label(__('parliament.people.fields.canton')),
                TextColumn::make('currentParlGroupMembership.parlGroup.abbreviation')
                    ->label(__('parliament.people.fields.parl_group'))
                    ->badge()
                    ->color(fn (Person $record) => Color::hex(
                        $record->currentParlGroupMembership?->parlGroup->color ?? ParlGroup::DEFAULT_COLOR,
                    )),
                TextColumn::make('currentPartyMembership.party.abbreviation')
                    ->label(__('parliament.people.fields.party')),
                TextColumn::make('currentCouncilMembership.seat_number')
                    ->label(__('parliament.people.fields.seat')),
            ])
            ->filters([
                TernaryFilter::make('active_today')
                    ->label(__('parliament.people.filters.active_today'))
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('councilMemberships', fn (Builder $m) => CouncilMembership::whereActiveOn($m, CarbonImmutable::today())),
                        false: fn (Builder $query) => $query->whereDoesntHave('councilMemberships', fn (Builder $m) => CouncilMembership::whereActiveOn($m, CarbonImmutable::today())),
                    ),
                SelectFilter::make('council')
                    ->label(__('parliament.people.fields.council'))
                    ->options(Council::options())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereHas(
                        'councilMemberships',
                        fn (Builder $m) => CouncilMembership::whereActiveOn($m->where('council', $data['value']), CarbonImmutable::today()),
                    ) : $query),
                SelectFilter::make('parl_group')
                    ->label(__('parliament.people.fields.parl_group'))
                    ->options(fn () => ParlGroup::query()->where('active', true)->orderBy('abbreviation')->pluck('name_de', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereHas(
                        'parlGroupMemberships',
                        fn (Builder $m) => ParlGroupMembership::whereActiveOn($m->where('parl_group_id', $data['value']), CarbonImmutable::today()),
                    ) : $query),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            CouncilMembershipsRelationManager::class,
            SeatAssignmentsRelationManager::class,
            ParlGroupMembershipsRelationManager::class,
            PartyMembershipsRelationManager::class,
            CommitteeMembershipsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPeople::route('/'),
            'view' => ViewPerson::route('/{record}'),
        ];
    }
}
