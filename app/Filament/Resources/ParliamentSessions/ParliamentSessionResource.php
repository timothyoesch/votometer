<?php

namespace App\Filament\Resources\ParliamentSessions;

use App\Filament\Concerns\ParliamentNavigation;
use App\Filament\Resources\ParliamentSessions\Pages\ManageParliamentSessions;
use App\Models\Parliament\ParliamentSession;
use App\Support\Audit;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * «Sessionen» (D-096): the sessions from OData, read-only, and the ones super
 * admins enter for the coming months. Session days decide when tracked
 * affairs are synced every two hours (D-094).
 */
class ParliamentSessionResource extends Resource
{
    use ParliamentNavigation;

    protected static ?string $model = ParliamentSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return __('parliament.sessions.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('parliament.sessions.plural');
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof ParliamentSession && $record->isManual();
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof ParliamentSession && $record->isManual();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('parliament.sessions.fields.name'))
                    ->placeholder(__('parliament.sessions.name_placeholder'))
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                DatePicker::make('start_date')
                    ->label(__('parliament.sessions.fields.start_date'))
                    ->required(),
                DatePicker::make('end_date')
                    ->label(__('parliament.sessions.fields.end_date'))
                    ->required()
                    ->afterOrEqual('start_date'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('start_date', 'desc')
            ->description(__('parliament.sessions.description'))
            ->columns([
                TextColumn::make('name')->label(__('parliament.sessions.fields.name'))->searchable(),
                TextColumn::make('start_date')->label(__('parliament.sessions.fields.start_date'))->date('d.m.Y')->sortable(),
                TextColumn::make('end_date')->label(__('parliament.sessions.fields.end_date'))->date('d.m.Y')->sortable(),
                TextColumn::make('source')
                    ->label(__('parliament.sessions.fields.source'))
                    ->formatStateUsing(fn (string $state) => __("parliament.sessions.sources.{$state}"))
                    ->badge()
                    ->color(fn (string $state) => $state === ParliamentSession::SOURCE_MANUAL ? 'warning' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label(__('parliament.sessions.fields.source'))
                    ->options([
                        ParliamentSession::SOURCE_ODATA => __('parliament.sessions.sources.odata'),
                        ParliamentSession::SOURCE_MANUAL => __('parliament.sessions.sources.manual'),
                    ]),
            ])
            ->recordActions([
                // Sessions from Curia Vista are read-only.
                EditAction::make()->visible(fn (ParliamentSession $record) => $record->isManual())->after(fn (ParliamentSession $record) => self::audit('parliament.session_updated', $record)),
                DeleteAction::make()->visible(fn (ParliamentSession $record) => $record->isManual())->after(fn (ParliamentSession $record) => self::audit('parliament.session_deleted', $record)),
            ]);
    }

    public static function audit(string $event, ParliamentSession $session): void
    {
        Audit::log($event, null, [
            'session_id' => $session->id,
            'name' => $session->name,
            'start_date' => $session->start_date->toDateString(),
            'end_date' => $session->end_date->toDateString(),
            'via' => 'admin',
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageParliamentSessions::route('/')];
    }
}
