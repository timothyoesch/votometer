<?php

namespace App\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\AffairDocument;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceExport;
use App\Notifications\WorkspaceDeletionRequested;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deleting a workspace (D-111): locked for seven days, then gone for good
 * with its files, guests, invitations, Kreise and tasks. The audit log
 * keeps one minimal entry.
 */
class WorkspaceDeletion
{
    public const int DAYS = 7;

    public function request(Workspace $workspace, User $by): void
    {
        $workspace->forceFill(['deletion_requested_at' => now(), 'deletion_requested_by' => $by->id])->save();
        Audit::log('workspace.deletion_requested', $workspace, [], $by);

        // The other owners hear of it, in case it wasn't agreed.
        $workspace->members()->wherePivot('role', WorkspaceRole::Owner->value)->whereKeyNot($by->id)->get()
            ->each(fn (User $owner) => $owner->notify(new WorkspaceDeletionRequested($workspace, $by->name)));
    }

    public function cancel(Workspace $workspace, ?User $by): void
    {
        $workspace->forceFill(['deletion_requested_at' => null, 'deletion_requested_by' => null])->save();
        Audit::log('workspace.deletion_cancelled', $workspace, [], $by);
    }

    public function purgeDue(): int
    {
        $due = Workspace::query()->whereNotNull('deletion_requested_at')
            ->where('deletion_requested_at', '<', CarbonImmutable::now()->subDays(self::DAYS))->get();

        $due->each(fn (Workspace $workspace) => $this->purge($workspace));

        return $due->count();
    }

    public function purge(Workspace $workspace): void
    {
        $id = $workspace->id;
        $requestedBy = $workspace->deletion_requested_by;

        // Files first: the database cascade wouldn't remove them.
        AffairDocument::query()->withoutGlobalScopes()->where('workspace_id', $id)->get()->each->delete();
        Storage::disk(WorkspaceExport::DISK)->deleteDirectory("exports/{$id}");

        // The audit log of its content goes with it (D-111).
        $subjects = ['workspace' => [$id]];
        foreach (['affair' => 'affairs', 'vote' => 'votes', 'scenario' => 'scenarios', 'comment' => 'comments', 'result' => 'results',
            'affair_document' => 'affair_documents', 'task' => 'tasks', 'circle' => 'circles', 'label' => 'labels', 'guest' => 'guests',
            'invite_link' => 'invite_links', 'workspace_invitation' => 'workspace_invitations'] as $type => $table) {
            $subjects[$type] = DB::table($table)->where('workspace_id', $id)->pluck('id')->map(fn ($v) => (string) $v)->all();
        }

        DB::transaction(function () use ($workspace, $subjects) {
            foreach ($subjects as $type => $ids) {
                foreach (array_chunk($ids, 1000) as $chunk) {
                    DB::table('activity_log')->where('subject_type', $type)->whereIn('subject_id', $chunk)->delete();
                }
            }
            DB::table('users')->where('current_workspace_id', $workspace->id)->update(['current_workspace_id' => null]);
            $workspace->delete();
        });

        Audit::log('workspace.purged', null, ['workspace_id' => $id, 'requested_by_id' => $requestedBy]);
    }
}
