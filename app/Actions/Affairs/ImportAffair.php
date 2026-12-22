<?php

namespace App\Actions\Affairs;

use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;
use App\Models\User;
use App\Models\Workspace;
use App\Parliament\Import\AffairNotFoundException;
use App\Parliament\Import\OfficialAffairImporter;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * «Geschäft importieren: 21.426» – fetches the affair from parliament and
 * starts tracking it in the workspace.
 */
class ImportAffair
{
    public function __construct(
        private readonly OfficialAffairImporter $importer,
        private readonly ApplyOfficialAffair $apply,
    ) {}

    /**
     * @throws AffairAlreadyTrackedException
     * @throws AffairNotFoundException
     * @throws \RuntimeException when the parliament API can't be reached
     */
    public function handle(Workspace $workspace, User $user, string $shortNumber): Affair
    {
        $shortNumber = trim($shortNumber);
        $this->ensureNotTracked($workspace, fn ($q) => $q->where('short_number', $shortNumber));

        $official = $this->importer->import($shortNumber);

        return DB::transaction(fn () => $this->track($workspace, $user, $official));
    }

    /**
     * Starts tracking an affair that is already stored. Call it inside a
     * transaction when more is saved with it (D-095).
     *
     * @throws AffairAlreadyTrackedException
     */
    public function track(Workspace $workspace, User $user, OfficialAffair $official): Affair
    {
        $this->ensureNotTracked($workspace, fn ($q) => $q->where(fn ($q) => $q
            ->where('official_affair_id', $official->id)
            ->orWhere('short_number', $official->short_number)));

        $affair = new Affair;
        $affair->workspace_id = $workspace->id;
        $affair->created_by = $user->id;
        $this->apply->handle($affair, $official);

        Audit::log('affair.imported', $affair, ['short_number' => $official->short_number], $user);

        return $affair;
    }

    /**
     * @param  callable(Builder<Affair>): mixed  $constraint
     */
    private function ensureNotTracked(Workspace $workspace, callable $constraint): void
    {
        $query = Affair::query()->where('workspace_id', $workspace->id);
        $constraint($query);
        $existing = $query->first();

        if ($existing !== null) {
            throw new AffairAlreadyTrackedException($existing);
        }
    }
}
