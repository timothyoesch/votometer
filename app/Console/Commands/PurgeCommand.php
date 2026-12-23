<?php

namespace App\Console\Commands;

use App\Models\WorkspaceExport;
use App\Workspaces\Trash;
use App\Workspaces\WorkspaceDeletion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes for good what is due (D-111): the trash after 30 days, exports
 * after 24 hours, workspaces seven days after their owner deleted them.
 */
class PurgeCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'votometer:purge';

    /**
     * @var string
     */
    protected $description = 'Papierkorb, Exporte und gelöschte Arbeitsbereiche endgültig löschen';

    public function handle(Trash $trash, WorkspaceDeletion $deletion): int
    {
        $items = $trash->purgeExpired();

        $exports = 0;
        WorkspaceExport::query()->where('expires_at', '<', now())->orWhere(fn ($q) => $q->where('status', '!=', 'ready')->where('created_at', '<', now()->subDay()))
            ->each(function (WorkspaceExport $export) use (&$exports) {
                if ($export->path !== null) {
                    Storage::disk(WorkspaceExport::DISK)->delete($export->path);
                }
                $export->delete();
                $exports++;
            });

        $workspaces = $deletion->purgeDue();

        $this->info("{$items} items from the trash, {$exports} exports and {$workspaces} workspaces deleted.");

        return self::SUCCESS;
    }
}
