<?php

namespace App\Actions\Affairs;

use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;
use App\Models\Scopes\WorkspaceScope;
use App\Parliament\Import\OfficialAffairImporter;

/**
 * Re-imports an official affair and updates every workspace affair that
 * tracks it (the official data is shared, PLAN.md §3.1).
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
        // Always asks the source, even within the reuse window (D-094).
        $official = $this->importer->import($official->short_number, force: true);

        $affairs = Affair::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('official_affair_id', $official->id)
            ->get();

        foreach ($affairs as $affair) {
            $this->apply->handle($affair, $official);
        }

        return $affairs->count();
    }
}
