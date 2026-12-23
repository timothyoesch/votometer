<?php

namespace App\Parliament\Public;

use App\Enums\Council;
use App\Enums\OfficialDecision;
use App\Models\Parliament\Person;
use App\Parliament\ODataClient;
use App\Parliament\OpenParlDataClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * How a member voted in the current legislature (D-109), loaded on demand
 * from the official sources and cached for a day. Never from what a
 * workspace imported, so the page reveals nothing about workspaces.
 */
class MemberVotes
{
    public const int CACHE_SECONDS = 86400;

    public function __construct(
        private readonly ODataClient $odata,
        private readonly OpenParlDataClient $openParlData,
        private readonly Legislature $legislature,
    ) {}

    /**
     * The cached list, newest first, or null if not loaded yet.
     *
     * @return list<array<string, mixed>>|null
     */
    public function cached(Person $person, Council $council): ?array
    {
        /** @var list<array<string, mixed>>|null $rows */
        $rows = Cache::get($this->key($person, $council));

        return $rows;
    }

    public function failed(Person $person, Council $council): bool
    {
        return Cache::has($this->key($person, $council).':failed');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function load(Person $person, Council $council): array
    {
        $catalogue = $this->catalogue($council);
        $decisions = $council === Council::NR ? $this->nationalCouncil($person) : $this->councilOfStates($person);

        $rows = [];
        foreach ($decisions as $key => $decision) {
            if (isset($catalogue[$key])) {
                $rows[] = [...$catalogue[$key], 'decision' => $decision->value];
            }
        }
        usort($rows, fn (array $a, array $b) => strcmp((string) $b['date'], (string) $a['date']));

        Cache::put($this->key($person, $council), $rows, self::CACHE_SECONDS);
        Cache::forget($this->key($person, $council).':failed');

        return $rows;
    }

    public function markFailed(Person $person, Council $council): void
    {
        Cache::put($this->key($person, $council).':failed', true, 600);
    }

    /**
     * Every vote of the council in this legislature, by public key.
     *
     * @return array<string, array<string, mixed>>
     */
    public function catalogue(Council $council): array
    {
        $legislature = $this->legislature->current();

        /** @var array<string, array<string, mixed>> $rows */
        $rows = Cache::remember("public:votes:{$council->value}:{$legislature['id']}", self::CACHE_SECONDS, function () use ($council, $legislature) {
            $rows = [];

            if ($council === Council::NR) {
                $votes = $this->odata->rows('Vote', "Language eq 'DE' and IdLegislativePeriod eq {$legislature['id']}", [
                    '$select' => 'ID,BusinessShortNumber,BusinessTitle,Subject,MeaningYes,MeaningNo,VoteEnd',
                ]);
                foreach ($votes as $row) {
                    $key = (string) new VoteKey(Council::NR, (string) $row['ID']);
                    $rows[$key] = [
                        'key' => $key,
                        'date' => ODataClient::dateTime($row['VoteEnd'] ?? null)?->toIso8601String(),
                        'shortNumber' => ODataClient::text($row['BusinessShortNumber'] ?? null),
                        'affairTitle' => ODataClient::text($row['BusinessTitle'] ?? null),
                        'subject' => ODataClient::text($row['Subject'] ?? null),
                        'meaningYes' => ODataClient::text($row['MeaningYes'] ?? null),
                        'meaningNo' => ODataClient::text($row['MeaningNo'] ?? null),
                    ];
                }

                return $rows;
            }

            // OpenParlData can't filter votings by date: all of them, then the legislature's.
            foreach ($this->openParlData->councilOfStatesVotings() as $row) {
                $date = isset($row['date']) ? CarbonImmutable::parse((string) $row['date'], 'Europe/Zurich') : null;
                if ($date === null || $date->toDateString() < $legislature['start']) {
                    continue;
                }
                $key = VoteKey::fromSource('openparldata', (string) ($row['external_id'] ?? ''));
                if ($key === null) {
                    continue;
                }
                $rows[(string) $key] = [
                    'key' => (string) $key,
                    'date' => $date->toIso8601String(),
                    'shortNumber' => null,
                    'affairTitle' => isset($row['affair_title']['de']) ? (string) $row['affair_title']['de'] : null,
                    'subject' => isset($row['title']['de']) ? (string) $row['title']['de'] : null,
                    'meaningYes' => isset($row['meaning_of_yes']['de']) ? (string) $row['meaning_of_yes']['de'] : null,
                    'meaningNo' => isset($row['meaning_of_no']['de']) ? (string) $row['meaning_of_no']['de'] : null,
                ];
            }

            return $rows;
        });

        return $rows;
    }

    /**
     * @return array<string, OfficialDecision>
     */
    private function nationalCouncil(Person $person): array
    {
        $legislature = $this->legislature->current();
        $decisions = [];

        foreach ($this->odata->rows('Voting', "Language eq 'DE' and IdLegislativePeriod eq {$legislature['id']} and PersonNumber eq {$person->person_number}", ['$select' => 'IdVote,Decision']) as $row) {
            $decision = self::decision(fn () => OfficialDecision::fromODataCode((int) $row['Decision']));
            if ($decision !== null) {
                $decisions[(string) new VoteKey(Council::NR, (string) $row['IdVote'])] = $decision;
            }
        }

        return $decisions;
    }

    /**
     * @return array<string, OfficialDecision>
     */
    private function councilOfStates(Person $person): array
    {
        $id = $this->openParlData->federalPersonId((int) $person->person_number);
        $decisions = [];

        foreach ($id === null ? [] : $this->openParlData->votesOfPerson($id) as $row) {
            $key = VoteKey::fromSource('openparldata', (string) ($row['voting_external_id'] ?? ''));
            $decision = self::decision(fn () => OfficialDecision::fromOpenParlData((string) ($row['vote'] ?? '')));
            if ($key !== null && $decision !== null) {
                $decisions[(string) $key] = $decision;
            }
        }

        return $decisions;
    }

    /**
     * An unknown code skips that one row, not the whole list.
     *
     * @param  callable(): OfficialDecision  $decide
     */
    private static function decision(callable $decide): ?OfficialDecision
    {
        try {
            return $decide();
        } catch (\UnexpectedValueException) {
            return null;
        }
    }

    private function key(Person $person, Council $council): string
    {
        $legislature = $this->legislature->current();

        return "public:member-votes:{$person->person_number}:{$council->value}:{$legislature['id']}";
    }
}
