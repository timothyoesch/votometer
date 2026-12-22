<?php

namespace App\Tally;

use App\Models\Parliament\CouncilMembership;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who counts in an Entscheid (D-106): the council on the roster day, or the
 * Kommission with its substitutes. Members come as council memberships, so
 * every view has canton, Fraktion and party of that day.
 */
final readonly class VoteRoster
{
    /**
     * @param  Collection<int, CouncilMembership>  $members  who counts
     * @param  int  $size  seats: the council's, or the Kommission's regular members
     * @param  int|null  $presidingId  presides: council president, or chair of the Kommission
     * @param  bool  $chairVotes  a Kommission: the presiding member votes and breaks a tie
     * @param  array<int, int>  $substitutes  substitute => the member they stand in for
     */
    public function __construct(
        public Collection $members,
        public int $size,
        public ?int $presidingId,
        public bool $chairVotes = false,
        public array $substitutes = [],
    ) {}

    /**
     * @return list<int>
     */
    public function personIds(): array
    {
        return array_values(array_map('intval', $this->members->pluck('person_id')->all()));
    }
}
