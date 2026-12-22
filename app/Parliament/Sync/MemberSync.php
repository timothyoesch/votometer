<?php

namespace App\Parliament\Sync;

use App\Enums\Council;
use App\Models\Parliament\Canton;
use App\Models\Parliament\Committee;
use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\CouncilPresidency;
use App\Models\Parliament\ParlGroup;
use App\Models\Parliament\ParlGroupMembership;
use App\Models\Parliament\Party;
use App\Models\Parliament\PartyMembership;
use App\Models\Parliament\Person;
use App\Models\Parliament\PersonInterest;
use App\Parliament\Data\CantonData;
use App\Parliament\Data\CommitteeData;
use App\Parliament\Data\MembershipData;
use App\Parliament\Data\ParlGroupData;
use App\Parliament\Data\PartyData;
use App\Parliament\Data\PersonData;
use App\Parliament\ODataClient;
use App\Parliament\SeatHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Syncs members of the National Council and the Council of States with their
 * dated memberships (PLAN.md §5 "SyncParliamentMembersJob").
 *
 * Order matters: reference data first, then people, then memberships.
 */
class MemberSync
{
    /** @var array<string, array<string, int|string>> */
    private array $stats = [];

    public function __construct(
        private readonly ODataClient $odata,
        private readonly LanguageSync $languages,
        private readonly SeatHistory $seats,
    ) {}

    /**
     * @return array<string, array<string, int|string>>
     */
    public function run(CarbonImmutable $today): array
    {
        $this->stats = [];

        $cantons = $this->syncReference('cantons', Canton::class, 'Canton', 'CantonNumber', CantonData::fromOData(...));
        $parties = $this->syncReference('parties', Party::class, 'Party', 'PartyNumber', PartyData::fromOData(...));
        $groups = $this->syncReference('parl_groups', ParlGroup::class, 'ParlGroup', 'ParlGroupNumber', ParlGroupData::fromOData(...));
        $this->fillMissingColors();
        $committees = $this->syncReference('committees', Committee::class, 'Committee', 'CommitteeNumber', CommitteeData::fromOData(...));

        $mandates = $this->councilMandates();
        $people = $this->syncPeople($mandates);

        DB::transaction(function () use ($mandates, $people, $cantons, $groups, $parties, $committees, $today) {
            $this->syncCouncilMemberships($mandates, $people, $cantons);
            $this->syncParlGroupMemberships($people, $groups);
            $this->syncPartyMemberships($people, $parties);
            $this->syncCommitteeMemberships($people, $committees);
            $this->syncSeats($people, $today);
            $this->syncInterests($people);
        });

        $this->stats['languages'] = $this->languages->run($today);

        return $this->stats;
    }

    /**
     * Entities with one row per language, merged into one record (DE + FR names).
     *
     * @param  class-string<Model>  $model
     * @param  callable(array<string, mixed>, array<string, mixed>|null): object  $map
     * @return array<int, int> parl number => our id
     */
    private function syncReference(string $name, string $model, string $entity, string $key, callable $map): array
    {
        $de = $this->odata->rowsIn($entity, 'DE')->keyBy($key)->all();
        $fr = $this->odata->rowsIn($entity, 'FR')->keyBy($key)->all();

        $rows = [];
        foreach ($de as $number => $row) {
            /** @var CantonData|PartyData|ParlGroupData|CommitteeData $data */
            $data = $map($row, $fr[$number] ?? null);
            $rows[] = $data->toRow();
        }

        $this->stats[$name] = ['fetched' => count($de), 'upserted' => Upserter::upsert($model, $rows, ['parl_number'])];

        /** @var array<int, int> $ids */
        $ids = $model::query()->pluck('id', 'parl_number')->all();

        return $ids;
    }

    /**
     * Parl groups without a colour (GL on 11.12.2026) take the colour of their
     * latest Voting row (D-020). Admins can override colours in Filament.
     */
    private function fillMissingColors(): void
    {
        $filled = 0;

        foreach (ParlGroup::query()->where('active', true)->whereNull('color_hex')->get() as $group) {
            $row = $this->odata->rows('Voting', "Language eq 'DE' and ParlGroupCode eq '{$group->code}'", [
                '$orderby' => 'IdVote desc',
                '$top' => 1,
                '$select' => 'IdVote,ParlGroupCode,ParlGroupColour',
            ])->first();

            $color = ParlGroup::normalizeColor(ODataClient::text($row['ParlGroupColour'] ?? null));

            if ($color !== null) {
                $group->update(['color_hex' => $color]);
                $filled++;
            }
        }

        $this->stats['parl_groups']['colors_from_votings'] = $filled;
    }

    /**
     * NR and SR mandates. The API repeats a mandate once per parl-group period
     * inside it; one row per ID is the mandate (docs/parliament-api.md §4.1).
     *
     * @return Collection<string, MembershipData>
     */
    private function councilMandates(): Collection
    {
        $rows = $this->odata->rowsIn('MemberCouncilHistory', 'DE', 'Council eq 1 or Council eq 2');
        $fetched = 0;

        $mandates = $rows
            ->tapEach(function () use (&$fetched) {
                $fetched++;
            })
            ->map(MembershipData::council(...))
            ->filter(fn (MembershipData $m) => $m->council !== null && $m->startDate !== null)
            ->keyBy('parlId')
            ->collect();

        $this->stats['council_memberships'] = ['fetched' => $fetched, 'unique' => $mandates->count()];

        return $mandates;
    }

    /**
     * Everyone who ever sat in the NR or SR.
     *
     * @param  Collection<string, MembershipData>  $mandates
     * @return array<int, int> person number => our id
     */
    private function syncPeople(Collection $mandates): array
    {
        $wanted = $mandates->pluck('personNumber')->unique()->flip();
        $now = now()->toDateTimeString();

        $rows = [];
        foreach ($this->odata->rowsIn('Person', 'DE') as $row) {
            if (isset($wanted[(int) $row['PersonNumber']])) {
                $rows[(int) $row['PersonNumber']] = [...PersonData::fromOData($row)->toRow(), 'synced_at' => $now];
            }
        }

        // A member missing from `Person`: take the name from the mandate.
        $missing = 0;
        foreach ($mandates as $mandate) {
            if (! isset($rows[$mandate->personNumber])) {
                $rows[$mandate->personNumber] = [...PersonData::fromOData($mandate->raw)->toRow(), 'synced_at' => $now];
                $missing++;
            }
        }

        $this->stats['people'] = [
            'upserted' => Upserter::upsert(Person::class, array_values($rows), ['person_number']),
            'missing_in_person' => $missing,
        ];

        /** @var array<int, int> $ids */
        $ids = Person::query()->pluck('id', 'person_number')->all();

        return $ids;
    }

    /**
     * @param  Collection<string, MembershipData>  $mandates
     * @param  array<int, int>  $people
     * @param  array<int, int>  $cantons
     */
    private function syncCouncilMemberships(Collection $mandates, array $people, array $cantons): void
    {
        $rows = $mandates->map(fn (MembershipData $m) => [
            'parl_id' => $m->parlId,
            'person_id' => $people[$m->personNumber],
            'council' => $m->council?->value,
            'canton_id' => $cantons[$m->cantonNumber] ?? null,
            'start_date' => $m->startDate?->toDateString(),
            'end_date' => $m->endDate?->toDateString(),
            'raw' => json_encode($m->raw, JSON_THROW_ON_ERROR),
        ])->values()->all();
        $rows = array_values($rows);

        $this->stats['council_memberships'] += [
            'upserted' => Upserter::upsert(CouncilMembership::class, $rows, ['parl_id']),
            'deleted' => Upserter::prune(CouncilMembership::class, 'parl_id', array_values($mandates->keys()->all())),
        ];
    }

    /**
     * @param  array<int, int>  $people
     * @param  array<int, int>  $groups
     */
    private function syncParlGroupMemberships(array $people, array $groups): void
    {
        $this->syncMemberships('parl_group_memberships', ParlGroupMembership::class, 'MemberParlGroupHistory',
            MembershipData::parlGroup(...), $people,
            fn (MembershipData $m) => isset($groups[$m->groupNumber]) ? [
                'parl_group_id' => $groups[$m->groupNumber],
                'function' => $m->function,
            ] : null);
    }

    /**
     * @param  array<int, int>  $people
     * @param  array<int, int>  $parties
     */
    private function syncPartyMemberships(array $people, array $parties): void
    {
        $this->syncMemberships('party_memberships', PartyMembership::class, 'MemberPartyHistory',
            MembershipData::party(...), $people,
            fn (MembershipData $m) => isset($parties[$m->groupNumber]) ? ['party_id' => $parties[$m->groupNumber]] : null);
    }

    /**
     * Committee memberships, and from the two Büro committees the council presidencies (D-033).
     *
     * @param  array<int, int>  $people
     * @param  array<int, int>  $committees
     */
    private function syncCommitteeMemberships(array $people, array $committees): void
    {
        $bureaus = [];
        foreach (Council::cases() as $council) {
            $bureaus[$council->bureauCommitteeNumber()] = $council;
        }

        $presidencies = [];

        $this->syncMemberships('committee_memberships', CommitteeMembership::class, 'MemberCommitteeHistory',
            MembershipData::committee(...), $people,
            function (MembershipData $m) use ($committees, $bureaus, $people, &$presidencies) {
                if (! isset($committees[$m->groupNumber])) {
                    return null;
                }

                if (isset($bureaus[$m->groupNumber]) && $m->functionCode === CommitteeMembership::FUNCTION_PRESIDENT) {
                    $presidencies[] = [
                        'parl_id' => $m->parlId,
                        'person_id' => $people[$m->personNumber],
                        'council' => $bureaus[$m->groupNumber]->value,
                        'start_date' => $m->startDate?->toDateString(),
                        'end_date' => $m->endDate?->toDateString(),
                    ];
                }

                return [
                    'committee_id' => $committees[$m->groupNumber],
                    'function_code' => $m->functionCode,
                    'function' => $m->function,
                ];
            });

        $this->stats['council_presidencies'] = [
            'upserted' => Upserter::upsert(CouncilPresidency::class, $presidencies, ['parl_id']),
            'deleted' => Upserter::prune(CouncilPresidency::class, 'parl_id', array_column($presidencies, 'parl_id')),
        ];
    }

    /**
     * Generic dated-membership sync for one OData history entity.
     *
     * @param  class-string<Model>  $model
     * @param  callable(array<string, mixed>): MembershipData  $parse
     * @param  array<int, int>  $people
     * @param  callable(MembershipData): (array<string, mixed>|null)  $columns  Null skips the row.
     */
    private function syncMemberships(string $name, string $model, string $entity, callable $parse, array $people, callable $columns): void
    {
        $rows = [];
        $fetched = 0;
        $skipped = 0;

        foreach ($this->odata->rowsIn($entity, 'DE') as $row) {
            $fetched++;
            $membership = $parse($row);

            if (! isset($people[$membership->personNumber]) || $membership->startDate === null) {
                continue; // not an NR/SR member, or no start date
            }

            $extra = $columns($membership);

            if ($extra === null) {
                $skipped++;

                continue;
            }

            $rows[$membership->parlId] = [
                'parl_id' => $membership->parlId,
                'person_id' => $people[$membership->personNumber],
                ...$extra,
                'start_date' => $membership->startDate->toDateString(),
                'end_date' => $membership->endDate?->toDateString(),
            ];
        }

        $this->stats[$name] = [
            'fetched' => $fetched,
            'upserted' => Upserter::upsert($model, array_values($rows), ['parl_id']),
            'skipped_unknown_reference' => $skipped,
            'deleted' => Upserter::prune($model, 'parl_id', array_keys($rows)),
        ];
    }

    /**
     * Seat numbers of today's members (OData `SeatOrganisationNr/Sr`), and
     * the seat history (D-097): OData has no dates, so a change is recorded
     * on the day the sync sees it. Runs in the sync's transaction.
     *
     * @param  array<int, int>  $people
     */
    private function syncSeats(array $people, CarbonImmutable $today): void
    {
        CouncilMembership::query()->whereNotNull('seat_number')->update(['seat_number' => null]);

        foreach (Council::cases() as $council) {
            /** @var array<int, CouncilMembership> $mandates person id => today's mandate */
            $mandates = CouncilMembership::query()->where('council', $council)->activeOn($today)
                ->orderBy('start_date')->get()->keyBy('person_id')->all();
            $seats = [];
            $unmatched = 0;

            foreach ($this->odata->rowsIn('SeatOrganisation'.ucfirst(strtolower($council->value)), 'DE') as $row) {
                $mandate = $mandates[$people[(int) $row['PersonNumber']] ?? 0] ?? null;

                if ($mandate === null) {
                    $unmatched++;

                    continue;
                }

                $mandate->update(['seat_number' => (int) $row['SeatNumber']]);
                $seats[$mandate->person_id] = ['seat' => (int) $row['SeatNumber'], 'mandate_start' => $mandate->start_date];
            }

            $this->stats['seats_'.strtolower($council->value)] = [
                'assigned' => count($seats),
                'unmatched' => $unmatched,
                ...$this->seats->record($council, $seats, $today),
            ];
        }
    }

    /**
     * Interessenbindungen from the register (OData `PersonInterest`, D-100).
     * The register has no end dates: what is no longer listed is deleted.
     * German rows only; the organisation names are the same in French.
     *
     * @param  array<int, int>  $people
     */
    private function syncInterests(array $people): void
    {
        $rows = [];
        $fetched = 0;

        foreach ($this->odata->rowsIn('PersonInterest', 'DE') as $row) {
            $fetched++;
            $person = $people[(int) $row['PersonNumber']] ?? null;
            $organisation = ODataClient::text($row['InterestName'] ?? null);

            if ($person === null || $organisation === null) {
                continue;
            }

            $rows[(string) $row['ID']] = [
                'parl_id' => (string) $row['ID'],
                'person_id' => $person,
                'organisation' => mb_substr($organisation, 0, 500),
                'legal_form' => ODataClient::text($row['InterestTypeText'] ?? null),
                'body' => ODataClient::text($row['OrganizationTypeText'] ?? null),
                'function' => ODataClient::text($row['FunctionInAgencyText'] ?? null),
                'paid' => (bool) ($row['Paid'] ?? false),
                'date_from' => ODataClient::date($row['DateFrom'] ?? null)?->toDateString(),
                'sort_order' => (int) ($row['SortOrder'] ?? 0),
                'agency' => ODataClient::text($row['Agency'] ?? null),
            ];
        }

        $this->stats['person_interests'] = [
            'fetched' => $fetched,
            'upserted' => Upserter::upsert(PersonInterest::class, array_values($rows), ['parl_id']),
            'deleted' => Upserter::prune(PersonInterest::class, 'parl_id', array_keys($rows)),
        ];
    }
}
