<?php

namespace App\Actions\Affairs;

use App\Events\OfficialAffairImported;
use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;
use App\Models\Scopes\WorkspaceScope;
use App\Parliament\Import\OfficialAffairImporter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Re-imports an official affair; every workspace affair that tracks it
 * follows (the official data is shared, PLAN.md §3.1).
 */
class RefreshOfficialAffair
{
    public function __construct(
        private readonly OfficialAffairImporter $importer,
        private readonly ApplyOfficialAffair $apply,
    ) {}

    /**
     * @return int number of workspace affairs updated
     *
     * @throws \RuntimeException when the parliament API can't be reached
     */
    public function handle(OfficialAffair $official): int
    {
        // Always asks the source, even within the reuse window (D-094); the
        // import applies it everywhere (applyEverywhere()).
        $official = $this->importer->import($official->short_number, force: true);

        return $this->tracking($official)->count();
    }

    /**
     * Listener of OfficialAffairImported: whoever fetched the affair (a
     * public page, another workspace, a Resultat), the workspace copies
     * show the same status as the change log and the digest (D-113).
     */
    public function applyEverywhere(OfficialAffairImported $event): void
    {
        foreach ($this->tracking($event->affair)->get() as $affair) {
            $this->apply->handle($affair, $event->affair);
        }
    }

    /**
     * @return Builder<Affair>
     */
    private function tracking(OfficialAffair $official): Builder
    {
        return Affair::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('official_affair_id', $official->id);
    }
}
