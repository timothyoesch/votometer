<?php

namespace App\Parliament\Import;

use App\Enums\Council;
use App\Enums\OfficialChangeKind;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialVote;
use App\Parliament\Changes;
use RuntimeException;

/**
 * Finds the official votes on a tracked affair that are new since it was
 * first imported, stores them globally and logs them. They are not added to
 * any workspace: each workspace decides which results it adds (D-090, D-094).
 */
class NewOfficialVotes
{
    /** A run stops here; the rest follows in the next one. */
    public const MAX_PER_RUN = 30;

    public function __construct(
        private readonly OfficialVoteFinder $finder,
        private readonly OfficialVoteImporter $importer,
    ) {}

    /**
     * @return array{found: int, failed: list<string>}
     */
    public function handle(OfficialAffair $affair): array
    {
        $found = 0;
        $failed = [];

        foreach (Council::cases() as $council) {
            try {
                $candidates = $this->finder->forAffair($affair, $council);
            } catch (RuntimeException $e) {
                $failed[] = "{$council->value}: {$e->getMessage()}";

                continue;
            }

            $stored = OfficialVote::query()->where('official_affair_id', $affair->id)
                ->where('council', $council)->pluck('source_id')->all();

            foreach ($candidates as $candidate) {
                $new = ! in_array($candidate->sourceId, $stored, true)
                    // Votes from before the import are not news.
                    && $candidate->votedAt !== null && $candidate->votedAt->gt($affair->created_at);

                if (! $new || $found >= self::MAX_PER_RUN) {
                    continue;
                }

                try {
                    $vote = $this->importer->import($candidate, $affair);
                } catch (OfficialVoteImportException|RuntimeException $e) {
                    report($e);
                    $failed[] = "{$council->value} {$candidate->sourceId}: {$e->getMessage()}";

                    continue;
                }

                Changes::record($affair, OfficialChangeKind::Result, null, [
                    'council' => $council->value,
                    'number' => $vote->registration_number,
                    'subject' => $vote->subject ?? $vote->meaning_yes,
                    'yes' => $vote->yes_count,
                    'no' => $vote->no_count,
                ], $vote->voted_at, $vote);
                $found++;
            }
        }

        return ['found' => $found, 'failed' => $failed];
    }
}
