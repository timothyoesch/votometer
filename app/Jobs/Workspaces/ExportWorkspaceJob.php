<?php

namespace App\Jobs\Workspaces;

use App\Models\WorkspaceExport;
use App\Notifications\ExportReady;
use App\Workspaces\WorkspaceExporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Builds the ZIP of a workspace and sends a link to it (D-111).
 */
class ExportWorkspaceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly string $exportId) {}

    public function handle(WorkspaceExporter $exporter): void
    {
        $export = WorkspaceExport::query()->with(['workspace', 'requester'])->findOrFail($this->exportId);
        $disk = Storage::disk(WorkspaceExport::DISK);
        $path = "exports/{$export->workspace_id}/{$export->id}.zip";
        $disk->makeDirectory(dirname($path));

        try {
            $exporter->write($export->workspace, $disk->path($path));
        } catch (Throwable $e) {
            $export->forceFill(['status' => 'failed', 'finished_at' => now()])->save();
            report($e);

            return;
        }

        $export->forceFill([
            'status' => 'ready',
            'path' => $path,
            'size' => $disk->size($path),
            'finished_at' => now(),
            'expires_at' => now()->addHours(WorkspaceExport::HOURS),
        ])->save();

        $export->requester?->notify(new ExportReady($export));
    }
}
