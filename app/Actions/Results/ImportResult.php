<?php

namespace App\Actions\Results;

use App\Actions\Affairs\AffairAlreadyTrackedException;
use App\Actions\Affairs\ImportAffair;
use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Models\Affair;
use App\Models\Result;
use App\Models\User;
use App\Models\Workspace;
use App\Parliament\Import\AffairNotFoundException;
use App\Parliament\Import\OfficialAffairImporter;
use App\Parliament\Import\OfficialVoteFinder;
use App\Parliament\Import\OfficialVoteImporter;
use App\Parliament\Import\OfficialVoteImportException;
use App\Tally\OfficialResultService;
use Illuminate\Support\Facades\DB;

/**
 * «Resultat importieren» (D-095): adds an official result, and its affair if
 * the workspace doesn't track it yet. Both in one transaction, or neither.
 * The official data is stored globally before, like any import.
 */
class ImportResult
{
    public function __construct(
        private readonly OfficialAffairImporter $affairs,
        private readonly OfficialVoteFinder $finder,
        private readonly OfficialVoteImporter $votes,
        private readonly ImportAffair $importAffair,
        private readonly OfficialResultService $results,
    ) {}

    /**
     * @return array{result: Result, affairImported: bool}
     *
     * @throws AffairNotFoundException
     * @throws OfficialVoteImportException when the result can't be used
     * @throws ManualAffairException when the workspace has the affair entered by hand
     * @throws \RuntimeException when a source can't be reached
     */
    public function handle(Workspace $workspace, User $user, string $shortNumber, Council $council, string $sourceId, string $title, MajorityRule $rule): array
    {
        $official = $this->affairs->import($shortNumber);
        $candidate = collect($this->finder->forAffair($official, $council))->firstWhere('sourceId', $sourceId)
            ?? throw new OfficialVoteImportException(__('results.errors.not_found'));
        $imported = $this->votes->import($candidate, $official);

        return DB::transaction(function () use ($workspace, $user, $official, $candidate, $imported, $title, $rule) {
            $affairImported = false;

            try {
                $affair = $this->importAffair->track($workspace, $user, $official);
                $affairImported = true;
            } catch (AffairAlreadyTrackedException $e) {
                $affair = $e->affair;
            }

            if (! $affair->isImported()) {
                throw new ManualAffairException($affair);
            }

            /** @var Affair $affair */
            $result = $this->results->attach($affair, $candidate, $imported, $user, $title, $rule);

            return ['result' => $result, 'affairImported' => $affairImported];
        });
    }
}
