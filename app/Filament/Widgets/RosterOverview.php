<?php

namespace App\Filament\Widgets;

use App\Enums\Council;
use App\Enums\SyncType;
use App\Models\SyncRun;
use App\Parliament\HealthMessages;
use App\Parliament\Roster;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Admin dashboard: members per council today, vacancies from the last sync.
 */
class RosterOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected function getHeading(): ?string
    {
        return __('parliament.roster.heading');
    }

    protected function getStats(): array
    {
        $roster = app(Roster::class);
        $run = SyncRun::latestOf(SyncType::Members);
        $councils = $run?->stats['health']['councils'] ?? [];

        $stats = [];

        foreach (Council::cases() as $council) {
            $vacancies = array_map(HealthMessages::vacancy(...), $councils[$council->value]['vacancies'] ?? []);

            $stats[] = Stat::make($council->label(), __('parliament.roster.members', [
                'active' => $roster->count($council, CarbonImmutable::today()),
                'size' => $council->size(),
            ]))
                ->description($vacancies === [] ? (string) __('parliament.roster.no_vacancies') : implode(' · ', $vacancies))
                ->color($vacancies === [] ? 'success' : 'warning');
        }

        $stats[] = Stat::make(__('parliament.sync.singular'), $run === null
            ? __('parliament.roster.never_synced')
            : $run->status->label())
            ->description($run === null ? null : (string) __('parliament.roster.last_sync', [
                'date' => $run->started_at->format('d.m.Y H:i'),
            ]))
            ->color($run?->status->color() ?? 'gray');

        return $stats;
    }
}
