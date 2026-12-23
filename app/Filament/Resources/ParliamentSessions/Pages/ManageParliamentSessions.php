<?php

namespace App\Filament\Resources\ParliamentSessions\Pages;

use App\Filament\Resources\ParliamentSessions\ParliamentSessionResource;
use App\Models\Parliament\ParliamentSession;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageParliamentSessions extends ManageRecords
{
    protected static string $resource = ParliamentSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                // Entered by hand: the sync leaves it alone.
                ->mutateDataUsing(fn (array $data) => [...$data, 'source' => ParliamentSession::SOURCE_MANUAL, 'parl_id' => null])
                ->after(fn (ParliamentSession $record) => ParliamentSessionResource::audit('parliament.session_created', $record)),
        ];
    }
}
