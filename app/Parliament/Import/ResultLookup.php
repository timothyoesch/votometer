<?php

namespace App\Parliament\Import;

use App\Enums\Council;
use App\Models\Parliament\OfficialAffair;
use App\Parliament\ODataClient as O;
use RuntimeException;

/**
 * «Resultat importieren» (D-095): the official vote a pasted reference points
 * to, whichever affair it belongs to.
 *
 * With the affair's number (in the text, or typed in), its votes are searched
 * as on the affair page. Links to a record PDF carry no affair number: then
 * the National Council is searched by vote number, which can give several
 * votes to choose from. The Council of States can't be searched that way, so
 * the affair number is asked for.
 */
class ResultLookup
{
    public function __construct(
        private readonly OfficialAffairImporter $affairs,
        private readonly OfficialVoteFinder $finder,
    ) {}

    /**
     * @return list<array{shortNumber: string, affairTitle: string|null, candidate: OfficialVoteCandidate}>
     *
     * @throws VoteReferenceException
     * @throws RuntimeException when a source can't be reached
     */
    public function find(string $text, ?string $shortNumber = null): array
    {
        $reference = VoteReference::parse($text);
        $number = $reference->shortNumber ?? self::shortNumber($shortNumber);

        if ($number !== null) {
            return $this->inAffair($number, $reference);
        }

        if ($reference->council === Council::SR) {
            throw new VoteReferenceException('affair_needed', ['reference' => $reference->label()]);
        }

        $found = array_map(fn (OfficialVoteCandidate $c) => [
            'shortNumber' => (string) O::text($c->raw['BusinessShortNumber'] ?? null),
            'affairTitle' => O::text($c->raw['BusinessTitle'] ?? null),
            'candidate' => $c,
        ], $this->finder->nationalCouncilByNumber($reference->number));

        $found = array_values(array_filter($found, fn (array $f) => $f['shortNumber'] !== ''));

        return $found ?: throw new VoteReferenceException('affair_needed', ['reference' => $reference->label()]);
    }

    /**
     * @return list<array{shortNumber: string, affairTitle: string|null, candidate: OfficialVoteCandidate}>
     */
    private function inAffair(string $number, VoteReference $reference): array
    {
        try {
            // Stored globally, so the import step finds it again (D-094).
            $official = $this->affairs->import($number);
        } catch (AffairNotFoundException) {
            throw new VoteReferenceException('unknown_number', ['affair' => $number]);
        }

        $candidates = $this->finder->byNumber($official, $reference->number, $reference->council)
            ?: throw new VoteReferenceException('not_found', ['affair' => $number, 'number' => $reference->number]);

        return array_map(fn (OfficialVoteCandidate $c) => self::entry($official, $c), $candidates);
    }

    /**
     * @return array{shortNumber: string, affairTitle: string|null, candidate: OfficialVoteCandidate}
     */
    private static function entry(OfficialAffair $official, OfficialVoteCandidate $candidate): array
    {
        return ['shortNumber' => $official->short_number, 'affairTitle' => $official->title_de, 'candidate' => $candidate];
    }

    private static function shortNumber(?string $input): ?string
    {
        $number = trim((string) $input);

        return preg_match(OfficialAffairImporter::SHORT_NUMBER_PATTERN, $number) === 1 ? $number : null;
    }
}
