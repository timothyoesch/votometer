<?php

namespace App\Filament\Resources\SyncRuns\Pages;

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Filament\Resources\SyncRuns\SyncRunResource;
use App\Jobs\Parliament\SyncAffairsJob;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Jobs\Parliament\SyncPortraitsJob;
use App\Jobs\Parliament\SyncTopicsJob;
use App\Models\SyncRun;
use App\Support\Audit;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSyncRuns extends ListRecords
{
    protected static string $resource = SyncRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                $this->startAction('start_members', SyncType::Members),
                $this->startAction('start_topics', SyncType::Topics),
                $this->startAction('start_portraits', SyncType::Portraits),
                $this->startAction('start_affairs', SyncType::Affairs),
            ])
                ->label(__('parliament.sync.actions.start'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->button(),
        ];
    }

    private function startAction(string $name, SyncType $type): Action
    {
        return Action::make($name)
            ->label(__("parliament.sync.actions.{$name}"))
            ->requiresConfirmation()
            ->action(function () use ($type) {
                if (SyncRun::query()->where('type', $type)->where('status', SyncStatus::Running)
                    ->where('started_at', '>', now()->subHour())->exists()) {
                    Notification::make()->title(__('parliament.sync.actions.already_running'))->warning()->send();

                    return;
                }

                $userId = auth()->id() === null ? null : (int) auth()->id();
                $job = match ($type) {
                    SyncType::Members => new SyncParliamentMembersJob($userId),
                    SyncType::Topics => new SyncTopicsJob($userId),
                    SyncType::Portraits => new SyncPortraitsJob($userId),
                    SyncType::Affairs => new SyncAffairsJob($userId),
                };

                dispatch($job);
                Audit::log('parliament.sync_started', null, ['type' => $type->value, 'via' => 'admin']);
                Notification::make()->title(__('parliament.sync.actions.queued'))->success()->send();
            });
    }
}
