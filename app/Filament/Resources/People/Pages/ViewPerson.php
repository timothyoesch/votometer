<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Resources\People\PersonResource;
use App\Models\Parliament\Person;
use App\Support\Audit;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewPerson extends ViewRecord
{
    protected static string $resource = PersonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // D-048: languages missing in the data can be set by hand.
            Action::make('setLanguage')
                ->label(__('parliament.people.set_language'))
                ->icon(Heroicon::OutlinedLanguage)
                ->fillForm(fn (Person $record) => ['language' => $record->language_source === 'admin' ? $record->language : ''])
                ->schema([
                    Select::make('language')
                        ->label(__('parliament.people.fields.language'))
                        ->options(['' => __('parliament.people.language_automatic'), ...__('parliament.people.languages')])
                        ->helperText(__('parliament.people.language_help')),
                ])
                ->action(function (Person $record, array $data): void {
                    $language = ($data['language'] ?? '') === '' ? null : $data['language'];

                    // Automatic: cleared now, filled again by the next member sync.
                    $record->forceFill([
                        'language' => $language,
                        'language_source' => $language === null ? null : 'admin',
                    ])->save();

                    Audit::log('person.language_set', $record, ['language' => $language, 'via' => 'admin']);
                    Notification::make()->title(__('parliament.people.language_saved'))->success()->send();
                }),
        ];
    }
}
