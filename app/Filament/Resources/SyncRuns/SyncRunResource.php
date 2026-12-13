<?php

namespace App\Filament\Resources\SyncRuns;

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Filament\Concerns\ParliamentNavigation;
use App\Filament\Concerns\ReadOnlyResource;
use App\Filament\Resources\SyncRuns\Pages\ListSyncRuns;
use App\Filament\Resources\SyncRuns\Pages\ViewSyncRun;
use App\Models\SyncRun;
use App\Parliament\HealthMessages;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SyncRunResource extends Resource
{
    use ParliamentNavigation, ReadOnlyResource;

    protected static ?string $model = SyncRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?int $navigationSort = 90;

    public static function getModelLabel(): string
    {
        return __('parliament.sync.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('parliament.sync.plural');
    }

    public static function duration(SyncRun $run): ?string
    {
        if ($run->finished_at === null) {
            return null;
        }

        $seconds = (int) $run->started_at->diffInSeconds($run->finished_at);

        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextEntry::make('type')->label(__('parliament.sync.fields.type'))
                    ->formatStateUsing(fn (SyncType $state) => $state->label()),
                TextEntry::make('status')->label(__('parliament.sync.fields.status'))->badge()
                    ->formatStateUsing(fn (SyncStatus $state) => $state->label())
                    ->color(fn (SyncStatus $state) => $state->color()),
                TextEntry::make('triggeredBy.name')->label(__('parliament.sync.fields.triggered_by'))
                    ->placeholder(__('parliament.sync.fields.scheduled')),
                TextEntry::make('started_at')->label(__('parliament.sync.fields.started_at'))->dateTime('d.m.Y H:i:s'),
                TextEntry::make('finished_at')->label(__('parliament.sync.fields.finished_at'))->dateTime('d.m.Y H:i:s')->placeholder('–'),
                TextEntry::make('duration')->label(__('parliament.sync.fields.duration'))
                    ->state(fn (SyncRun $record) => self::duration($record))->placeholder('–'),
                TextEntry::make('error')->label(__('parliament.sync.fields.error'))->columnSpanFull()
                    ->color('danger')->visible(fn (SyncRun $record) => $record->error !== null),
            ]),
            Section::make(__('parliament.roster.heading'))
                ->columnSpanFull()
                ->visible(fn (SyncRun $record) => isset($record->stats['health']))
                ->schema([
                    TextEntry::make('health_councils')->hiddenLabel()->listWithLineBreaks()
                        ->state(fn (SyncRun $record) => self::rosterLines($record)),
                    TextEntry::make('health_errors')->label(__('parliament.health.errors'))->listWithLineBreaks()->color('danger')
                        ->state(fn (SyncRun $record) => array_map(HealthMessages::message(...), $record->stats['health']['errors'] ?? []))
                        ->visible(fn (SyncRun $record) => ($record->stats['health']['errors'] ?? []) !== []),
                    TextEntry::make('health_warnings')->label(__('parliament.health.warnings'))->listWithLineBreaks()->color('warning')
                        ->state(fn (SyncRun $record) => array_map(HealthMessages::message(...), $record->stats['health']['warnings'] ?? []))
                        ->visible(fn (SyncRun $record) => ($record->stats['health']['warnings'] ?? []) !== []),
                ]),
            Section::make(__('parliament.sync.fields.stats'))->collapsed()->columnSpanFull()->schema([
                TextEntry::make('stats_json')->hiddenLabel()->fontFamily('mono')
                    ->state(fn (SyncRun $record) => json_encode(
                        collect($record->stats ?? [])->except('health')->all(),
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE,
                    ))
                    ->extraAttributes(['class' => 'whitespace-pre-wrap']),
            ]),
        ]);
    }

    /**
     * @return list<string>
     */
    public static function rosterLines(SyncRun $run): array
    {
        $lines = [];

        foreach ($run->stats['health']['councils'] ?? [] as $council => $info) {
            $lines[] = __("parliament.councils.{$council}").': '.__('parliament.roster.members', ['active' => $info['active'], 'size' => $info['size']]);

            foreach ($info['vacancies'] as $vacancy) {
                $lines[] = '– '.HealthMessages::vacancy($vacancy);
            }

            foreach ($info['upcoming'] as $change) {
                $lines[] = '– '.HealthMessages::upcoming($change);
            }
        }

        return $lines;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('triggeredBy'))
            ->defaultSort('started_at', 'desc')
            ->poll('10s')
            ->columns([
                TextColumn::make('type')->label(__('parliament.sync.fields.type'))
                    ->formatStateUsing(fn (SyncType $state) => $state->label()),
                TextColumn::make('status')->label(__('parliament.sync.fields.status'))->badge()
                    ->formatStateUsing(fn (SyncStatus $state) => $state->label())
                    ->color(fn (SyncStatus $state) => $state->color()),
                TextColumn::make('started_at')->label(__('parliament.sync.fields.started_at'))->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('duration')->label(__('parliament.sync.fields.duration'))
                    ->state(fn (SyncRun $record) => self::duration($record))->placeholder('–'),
                TextColumn::make('triggeredBy.name')->label(__('parliament.sync.fields.triggered_by'))
                    ->placeholder(__('parliament.sync.fields.scheduled')),
                TextColumn::make('error')->label(__('parliament.sync.fields.error'))->limit(60)->color('danger')->placeholder('–'),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('parliament.sync.fields.type'))
                    ->options(collect(SyncType::cases())->mapWithKeys(fn (SyncType $t) => [$t->value => $t->label()])->all()),
                SelectFilter::make('status')->label(__('parliament.sync.fields.status'))
                    ->options(collect(SyncStatus::cases())->mapWithKeys(fn (SyncStatus $s) => [$s->value => $s->label()])->all()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSyncRuns::route('/'),
            'view' => ViewSyncRun::route('/{record}'),
        ];
    }
}
