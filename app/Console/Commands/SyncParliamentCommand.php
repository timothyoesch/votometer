<?php

namespace App\Console\Commands;

use App\Enums\SyncStatus;
use App\Jobs\Parliament\SyncAffairsJob;
use App\Jobs\Parliament\SyncJob;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Jobs\Parliament\SyncPortraitsJob;
use App\Jobs\Parliament\SyncTopicsJob;
use App\Models\SyncRun;
use App\Parliament\HealthMessages;
use Illuminate\Console\Command;

/**
 * Runs the parliament sync now (e.g. right after installation), or puts it on the queue.
 */
class SyncParliamentCommand extends Command
{
    protected $signature = 'votometer:parliament:sync
        {what=all : members, topics, portraits, affairs oder all}
        {--queue : In die Warteschlange stellen statt sofort ausführen}
        {--force : Porträts neu herunterladen, auch wenn sie aktuell sind}';

    protected $description = 'Parlamentsdaten (Ratsmitglieder, Themen, Porträts) synchronisieren';

    public function handle(): int
    {
        $what = (string) $this->argument('what');
        $jobs = match ($what) {
            'members' => [new SyncParliamentMembersJob],
            'topics' => [new SyncTopicsJob],
            'portraits' => [new SyncPortraitsJob(force: (bool) $this->option('force'))],
            'affairs' => [new SyncAffairsJob],
            'all' => [new SyncTopicsJob, new SyncParliamentMembersJob, new SyncPortraitsJob(force: (bool) $this->option('force')), new SyncAffairsJob],
            default => null,
        };

        if ($jobs === null) {
            $this->components->error(__('parliament.sync.command.unknown', ['what' => $what]));

            return self::INVALID;
        }

        if ($this->option('queue')) {
            foreach ($jobs as $job) {
                dispatch($job);
            }
            $this->components->info(__('parliament.sync.command.queued'));

            return self::SUCCESS;
        }

        $failed = false;

        foreach ($jobs as $job) {
            $failed = ! $this->runNow($job) || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function runNow(SyncJob $job): bool
    {
        $label = $job->type()->label();
        $this->components->task($label, function () use ($job) {
            dispatch_sync($job);

            return true;
        });

        $run = SyncRun::latestOf($job->type());

        if ($run === null) {
            return false;
        }

        $health = $run->stats['health'] ?? null;

        if (is_array($health)) {
            foreach ($health['councils'] as $council => $info) {
                $this->line(sprintf('  %s: %d / %d', $council, $info['active'], $info['size']));

                foreach ($info['vacancies'] as $vacancy) {
                    $this->line('    '.HealthMessages::vacancy($vacancy));
                }
            }

            foreach ([...$health['errors'], ...$health['warnings']] as $message) {
                $this->components->warn(HealthMessages::message($message));
            }
        }

        if ($run->status === SyncStatus::Failed) {
            $this->components->error((string) $run->error);

            return false;
        }

        return true;
    }
}
