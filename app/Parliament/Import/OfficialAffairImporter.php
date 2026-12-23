<?php

namespace App\Parliament\Import;

use App\Enums\Council;
use App\Enums\OfficialChangeKind;
use App\Events\OfficialAffairImported;
use App\Models\Parliament\BusinessType;
use App\Models\Parliament\Committee;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialAffairRelation;
use App\Models\Parliament\OfficialBill;
use App\Models\Parliament\OfficialResolution;
use App\Models\Parliament\Person;
use App\Models\Parliament\Rapporteur;
use App\Models\Parliament\Topic;
use App\Parliament\Changes;
use App\Parliament\ODataClient as O;
use App\Parliament\ParliamentHtml;
use App\Parliament\Sync\Upserter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Imports one affair (Geschäft) into the global parliament tables:
 * Business (DE + FR), Bills, topics from Business.Tags, RelatedBusiness,
 * Rapporteur and Resolution (PLAN.md §5 "ImportAffairJob"). Idempotent.
 *
 * Data synced within `reuse_hours` is reused unless forced, and what changed
 * since the last import goes into the change log (D-094).
 */
class OfficialAffairImporter
{
    public const SHORT_NUMBER_PATTERN = '/^\d{2}\.\d{3,4}$/';

    public function __construct(private readonly O $odata) {}

    /**
     * The parliament's Business.ID for a short number: «21.426» → 20210426,
     * «24.2014» → 20242014. Two-digit years after next year are 19xx.
     */
    public static function businessId(string $shortNumber): ?int
    {
        if (preg_match('/^(\d{2})\.(\d{1,4})$/', $shortNumber, $match) !== 1) {
            return null;
        }

        $year = (int) $match[1];
        $year += $year > (int) now()->format('y') + 1 ? 1900 : 2000;

        return $year * 10000 + (int) $match[2];
    }

    /**
     * @param  bool  $force  fetch even if the stored data is recent
     *
     * @throws AffairNotFoundException
     * @throws \RuntimeException when the parliament API can't be reached
     */
    public function import(string $shortNumber, bool $force = false): OfficialAffair
    {
        $shortNumber = trim($shortNumber);
        $stored = OfficialAffair::query()->where('short_number', $shortNumber)->first();

        if (! $force && $stored?->synced_at !== null && $stored->synced_at->gt(now()->subHours((int) config('votometer.parliament.reuse_hours')))) {
            return $stored;
        }

        // By ID when we know or can derive it: the source answers that in
        // well under a second, a filter on the short number takes ~15 s
        // (measured 23.12.2026, D-113). The short number is the fallback.
        $id = $stored->parl_business_id ?? self::businessId($shortNumber);
        $filter = "ID eq {$id}";
        $de = $id === null ? null : $this->odata->rowsIn('Business', 'DE', $filter)->first();

        if ($de === null || O::text($de['BusinessShortNumber'] ?? null) !== $shortNumber) {
            $filter = "BusinessShortNumber eq '{$shortNumber}'";
            $de = $this->odata->rowsIn('Business', 'DE', $filter)->first();
        }

        if ($de === null) {
            throw new AffairNotFoundException($shortNumber);
        }

        $id = (int) $de['ID'];
        $fr = $this->odata->rowsIn('Business', 'FR', $filter)->first();
        $billsDe = $this->odata->rowsIn('Bill', 'DE', "BusinessNumber eq {$id}")->values()->all();
        $billsFr = $this->odata->rowsIn('Bill', 'FR', "BusinessNumber eq {$id}")->keyBy('BillNumber')->all();
        $related = $this->odata->rowsIn('RelatedBusiness', 'DE', "BusinessNumber eq {$id}")->values()->all();
        $rapporteurs = $this->odata->rowsIn('Rapporteur', 'DE', "BusinessNumber eq {$id}")->values()->all();
        $resolutions = $this->resolutions($billsDe);

        $affair = DB::transaction(function () use ($id, $de, $fr, $billsDe, $billsFr, $related, $rapporteurs, $resolutions) {
            $before = OfficialAffair::query()->where('parl_business_id', $id)->with('bills')->lockForUpdate()->first();
            $snapshot = $before === null ? null : [
                'affair' => $before,
                'bills' => $before->bills->pluck('title_de', 'number')->all(),
                'resolutions' => $before->resolutions()->pluck('parl_id')->all(),
            ];

            $affair = $this->saveAffair($de, $fr);
            $this->saveTopics($affair, $de);
            $bills = $this->saveBills($affair, $billsDe, $billsFr);
            $this->saveRelations($affair, $related);
            $this->saveRapporteurs($affair, $rapporteurs, $bills);
            $this->saveResolutions($affair, $resolutions, $bills);

            // The first import is no change.
            if ($snapshot !== null) {
                $this->logChanges($affair->refresh(), $snapshot);
            }

            return $affair->refresh();
        });

        OfficialAffairImported::dispatch($affair);

        return $affair;
    }

    /**
     * Decisions on all bills, bill 0 (the affair itself) included.
     *
     * @param  array<int, array<string, mixed>>  $bills
     * @return list<array<string, mixed>>
     */
    private function resolutions(array $bills): array
    {
        $ids = array_values(array_filter(array_map(fn (array $bill) => O::text($bill['ID'] ?? null), $bills)));

        if ($ids === []) {
            return [];
        }

        $filter = implode(' or ', array_map(fn (string $guid) => "IdBill eq guid'{$guid}'", $ids));

        return array_values($this->odata->rowsIn('Resolution', 'DE', $filter)->all());
    }

    /**
     * @param  list<array<string, mixed>>  $resolutions
     * @param  array<string, int>  $bills  bill GUID => our id
     */
    private function saveResolutions(OfficialAffair $affair, array $resolutions, array $bills): void
    {
        $rows = [];

        foreach ($resolutions as $row) {
            $date = O::date($row['ResolutionDate'] ?? null);

            if ($date === null) {
                continue;
            }

            $rows[] = [
                'parl_id' => (string) $row['ID'],
                'official_affair_id' => $affair->id,
                'official_bill_id' => $bills[(string) ($row['IdBill'] ?? '')] ?? null,
                'resolution_date' => $date->toDateString(),
                'council' => Council::fromODataCode($row['Council'] ?? null)?->value,
                'committee' => O::text($row['CommitteeAbbreviation1'] ?? null) ?? O::text($row['CommitteeAbbreviation'] ?? null),
                'text' => O::text($row['ResolutionText'] ?? null),
                'raw' => json_encode($row, JSON_THROW_ON_ERROR),
            ];
        }

        Upserter::upsert(OfficialResolution::class, $rows, ['parl_id']);
        $affair->resolutions()->whereNotIn('parl_id', array_column($rows, 'parl_id'))->delete();
    }

    /**
     * Compares with the data before this import (D-094).
     *
     * @param  array{affair: OfficialAffair, bills: array<mixed>, resolutions: array<mixed>}  $before
     */
    private function logChanges(OfficialAffair $affair, array $before): void
    {
        $old = $before['affair'];
        $lastSync = $old->synced_at;

        if ($old->status !== $affair->status) {
            Changes::record($affair, OfficialChangeKind::Status, ['status' => $old->status], ['status' => $affair->status], $affair->status_date);
        }

        if ($old->title_de !== $affair->title_de) {
            Changes::record($affair, OfficialChangeKind::Title, ['title' => $old->title_de], ['title' => $affair->title_de]);
        }

        $texts = array_values(array_filter(array_keys(ParliamentHtml::FIELDS), fn (string $field) => $old->{$field} !== $affair->{$field}));

        if ($texts !== []) {
            Changes::record($affair, OfficialChangeKind::Texts, null, ['fields' => $texts]);
        }

        $this->logBills($affair, $before['bills']);

        // Decisions dated well before the last sync were not new, only not
        // stored yet (e.g. affairs imported before decisions were synced).
        $since = ($lastSync ?? now())->copy()->subDays(14)->startOfDay();

        $affair->resolutions()->with('bill')
            ->whereNotIn('parl_id', $before['resolutions'])
            ->where('resolution_date', '>=', $since->toDateString())
            ->orderBy('resolution_date')
            ->each(fn (OfficialResolution $resolution) => Changes::record(
                $affair,
                OfficialChangeKind::Resolution,
                null,
                ['body' => $resolution->body(), 'bill' => $resolution->bill?->number, 'text' => $resolution->text],
                $resolution->resolution_date,
                $resolution,
            ));
    }

    /**
     * @param  array<mixed>  $before  number => title
     */
    private function logBills(OfficialAffair $affair, array $before): void
    {
        /** @var array<string, string|null> $after */
        $after = $affair->bills()->pluck('title_de', 'number')->all();
        $list = fn (array $numbers, array $titles) => array_values(array_map(fn ($number) => ['number' => (string) $number, 'title' => (string) ($titles[$number] ?? '')], $numbers));

        $added = $list(array_keys(array_diff_key($after, $before)), $after);
        $removed = $list(array_keys(array_diff_key($before, $after)), $before);
        $renamed = $list(array_keys(array_filter(array_intersect_key($after, $before), fn ($title, $number) => $before[$number] !== $title, ARRAY_FILTER_USE_BOTH)), $after);

        if ($added !== [] || $removed !== [] || $renamed !== []) {
            Changes::record($affair, OfficialChangeKind::Bills, null, ['added' => $added, 'removed' => $removed, 'renamed' => $renamed]);
        }
    }

    /**
     * @param  array<string, mixed>  $de
     * @param  array<string, mixed>|null  $fr
     */
    private function saveAffair(array $de, ?array $fr): OfficialAffair
    {
        $type = null;

        if (isset($de['BusinessType'])) {
            // Normally synced nightly (SyncTopicsJob); create it if that hasn't run yet.
            $type = BusinessType::query()->firstOrCreate(
                ['parl_id' => (int) $de['BusinessType']],
                ['name_de' => (string) O::text($de['BusinessTypeName']), 'abbreviation_de' => O::text($de['BusinessTypeAbbreviation'] ?? null)],
            );
        }

        return OfficialAffair::query()->updateOrCreate(
            ['parl_business_id' => (int) $de['ID']],
            [
                'short_number' => (string) O::text($de['BusinessShortNumber']),
                'title_de' => (string) O::text($de['Title']),
                'title_fr' => O::text($fr['Title'] ?? null),
                'business_type_id' => $type?->id,
                'category' => O::text($de['Category'] ?? null),
                'status' => O::text($de['BusinessStatusText'] ?? null),
                'status_date' => O::date($de['BusinessStatusDate'] ?? null),
                'submission_date' => O::date($de['SubmissionDate'] ?? null),
                'submitted_by' => O::text($de['SubmittedBy'] ?? null),
                'submission_council' => Council::fromODataCode($de['SubmissionCouncil'] ?? null),
                'first_council' => Council::fromODataCode($de['FirstCouncil1'] ?? null),
                'responsible_department' => O::text($de['ResponsibleDepartmentName'] ?? null),
                ...ParliamentHtml::texts($de),
                'federal_council_proposal_date' => O::date($de['FederalCouncilProposalDate'] ?? null),
                'raw' => $de,
                'synced_at' => now(),
            ],
        );
    }

    /**
     * Business.Tags = "24|36|52", TagNames = "Finanzwesen|Wissenschaft und Forschung|Umwelt".
     *
     * @param  array<string, mixed>  $de
     */
    private function saveTopics(OfficialAffair $affair, array $de): void
    {
        $ids = array_values(array_filter(explode('|', (string) ($de['Tags'] ?? '')), 'is_numeric'));
        $names = explode('|', (string) ($de['TagNames'] ?? ''));

        $topicIds = [];
        foreach ($ids as $index => $tagId) {
            $topicIds[] = Topic::query()->firstOrCreate(
                ['parl_tag_id' => (int) $tagId],
                ['name_de' => trim($names[$index] ?? $tagId)],
            )->id;
        }

        $affair->topics()->sync($topicIds);
    }

    /**
     * Bill 0 is the affair itself; real drafts start at 1 (docs/parliament-api.md §4.3).
     *
     * @param  array<int, array<string, mixed>>  $billsDe
     * @param  array<int|string, array<string, mixed>>  $billsFr
     * @return array<string, int> bill GUID => our id
     */
    private function saveBills(OfficialAffair $affair, array $billsDe, array $billsFr): array
    {
        $rows = [];

        foreach ($billsDe as $bill) {
            $number = (int) $bill['BillNumber'];

            if ($number < 1) {
                continue;
            }

            $rows[] = [
                'parl_id' => (string) $bill['ID'],
                'official_affair_id' => $affair->id,
                'bill_number' => $number,
                'number' => "{$affair->short_number}-{$number}",
                'title_de' => O::text($bill['Title'] ?? null),
                'title_fr' => O::text($billsFr[$number]['Title'] ?? null),
                'raw' => json_encode($bill, JSON_THROW_ON_ERROR),
            ];
        }

        Upserter::upsert(OfficialBill::class, $rows, ['parl_id']);
        $affair->bills()->whereNotIn('parl_id', array_column($rows, 'parl_id'))->delete();

        /** @var array<string, int> $ids */
        $ids = $affair->bills()->pluck('id', 'parl_id')->all();

        return $ids;
    }

    /**
     * The API can list the same related affair twice (seen for 21.426).
     *
     * @param  array<int, array<string, mixed>>  $related
     */
    private function saveRelations(OfficialAffair $affair, array $related): void
    {
        $rows = collect($related)
            ->unique('RelatedBusinessShortNumber')
            ->map(fn (array $row) => [
                'related_short_number' => (string) O::text($row['RelatedBusinessShortNumber']),
                'related_title' => O::text($row['RelatedBusinessTitle'] ?? null),
                'relation_type' => O::text($row['RelatedBusinessTypeName'] ?? null),
                'related_type_abbreviation' => O::text($row['RelatedBusinessTypeAbbreviation'] ?? null),
            ]);

        $known = OfficialAffair::query()->whereIn('short_number', $rows->pluck('related_short_number'))->pluck('id', 'short_number');

        foreach ($rows as $row) {
            OfficialAffairRelation::query()->updateOrCreate(
                ['official_affair_id' => $affair->id, 'related_short_number' => $row['related_short_number']],
                [...$row, 'related_official_affair_id' => $known[$row['related_short_number']] ?? null],
            );
        }

        $affair->relations()->whereNotIn('related_short_number', $rows->pluck('related_short_number'))->delete();

        // Relations of other affairs pointing at this one can now be linked.
        OfficialAffairRelation::query()
            ->where('related_short_number', $affair->short_number)
            ->whereNull('related_official_affair_id')
            ->update(['related_official_affair_id' => $affair->id]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rapporteurs
     * @param  array<string, int>  $bills
     */
    private function saveRapporteurs(OfficialAffair $affair, array $rapporteurs, array $bills): void
    {
        /** @var Collection<int, int> $people */
        $people = Person::query()->whereIn('person_number', array_column($rapporteurs, 'MemberCouncilNumber'))->pluck('id', 'person_number');
        $committees = Committee::query()->pluck('id', 'parl_number');

        $rows = [];
        foreach ($rapporteurs as $row) {
            $personNumber = (int) $row['MemberCouncilNumber'];

            $rows[] = [
                'parl_id' => (string) $row['ID'],
                'official_affair_id' => $affair->id,
                'official_bill_id' => $bills[(string) ($row['IdBill'] ?? '')] ?? null,
                'person_id' => $people[$personNumber] ?? null,
                'person_number' => $personNumber,
                'committee_id' => isset($row['CommitteeNumber']) ? ($committees[(int) $row['CommitteeNumber']] ?? null) : null,
            ];
        }

        Upserter::upsert(Rapporteur::class, $rows, ['parl_id']);
        $affair->rapporteurs()->whereNotIn('parl_id', array_column($rows, 'parl_id'))->delete();
    }
}
