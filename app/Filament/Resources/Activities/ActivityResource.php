<?php

namespace App\Filament\Resources\Activities;

use App\Contracts\Actor;
use App\Filament\Resources\Activities\Pages\ManageActivities;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Read-only view of the audit log. Entries are never edited or deleted here.
 */
class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 90;

    public static function getModelLabel(): string
    {
        return __('admin.activities.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.activities.plural');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('created_at')
                    ->label(__('admin.activities.fields.created_at'))
                    ->dateTime('d.m.Y H:i:s'),
                TextEntry::make('event')
                    ->label(__('admin.activities.fields.event')),
                TextEntry::make('subject_type')
                    ->label(__('admin.activities.fields.subject'))
                    ->formatStateUsing(fn (Activity $record): string => self::describe($record->subject_type, $record->subject_id)),
                TextEntry::make('causer_type')
                    ->label(__('admin.activities.fields.causer'))
                    ->formatStateUsing(fn (Activity $record): string => self::causerName($record))
                    ->placeholder(__('admin.activities.system')),
                KeyValueEntry::make('properties')
                    ->label(__('admin.activities.fields.properties'))
                    ->state(fn (Activity $record): array => collect($record->properties?->all() ?? [])
                        ->map(fn ($value) => is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value))
                        ->all())
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('causer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('admin.activities.fields.created_at'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
                TextColumn::make('event')
                    ->label(__('admin.activities.fields.event'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('subject_type')
                    ->label(__('admin.activities.fields.subject'))
                    ->formatStateUsing(fn (Activity $record): string => self::describe($record->subject_type, $record->subject_id)),
                TextColumn::make('causer_type')
                    ->label(__('admin.activities.fields.causer'))
                    ->formatStateUsing(fn (Activity $record): string => self::causerName($record))
                    ->placeholder(__('admin.activities.system')),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label(__('admin.activities.fields.event'))
                    ->options(fn (): array => Activity::query()->distinct()->orderBy('event')->pluck('event', 'event')->filter()->all()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    private static function describe(?string $type, int|string|null $id): string
    {
        if ($type === null) {
            return '–';
        }

        return $type.' '.$id;
    }

    private static function causerName(Activity $record): string
    {
        $causer = $record->causer;

        if ($causer instanceof Actor) {
            return $causer->actorName();
        }

        return self::describe($record->causer_type, $record->causer_id);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageActivities::route('/'),
        ];
    }
}
