<?php

namespace App\Parliament\Import;

use App\Enums\Council;
use App\Models\Parliament\BusinessType;
use App\Models\Parliament\Committee;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialAffairRelation;
use App\Models\Parliament\OfficialBill;
use App\Models\Parliament\Person;
use App\Models\Parliament\Rapporteur;
use App\Models\Parliament\Topic;
use App\Parliament\ODataClient as O;
use App\Parliament\ParliamentHtml;
use App\Parliament\Sync\Upserter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Imports one affair (Geschäft) into the global parliament tables:
 * Business (DE + FR), Bills, topics from Business.Tags, RelatedBusiness and
 * Rapporteur (PLAN.md §5 "ImportAffairJob"). Idempotent.
 */
class OfficialAffairImporter
{
    public const SHORT_NUMBER_PATTERN = '/^\d{2}\.\d{3,4}$/';

    public function __construct(private readonly O $odata) {}

    /**
     * @throws AffairNotFoundException
     * @throws \RuntimeException when the parliament API can't be reached
     */
    public function import(string $shortNumber): OfficialAffair
    {
        $shortNumber = trim($shortNumber);
        $filter = "BusinessShortNumber eq '{$shortNumber}'";

        $de = $this->odata->rowsIn('Business', 'DE', $filter)->first();

        if ($de === null) {
            throw new AffairNotFoundException($shortNumber);
        }

        $id = (int) $de['ID'];
        $fr = $this->odata->rowsIn('Business', 'FR', $filter)->first();
        $billsDe = $this->odata->rowsIn('Bill', 'DE', "BusinessNumber eq {$id}")->values()->all();
        $billsFr = $this->odata->rowsIn('Bill', 'FR', "BusinessNumber eq {$id}")->keyBy('BillNumber')->all();
        $related = $this->odata->rowsIn('RelatedBusiness', 'DE', "BusinessNumber eq {$id}")->values()->all();
        $rapporteurs = $this->odata->rowsIn('Rapporteur', 'DE', "BusinessNumber eq {$id}")->values()->all();

        return DB::transaction(function () use ($de, $fr, $billsDe, $billsFr, $related, $rapporteurs) {
            $affair = $this->saveAffair($de, $fr);
            $this->saveTopics($affair, $de);
            $bills = $this->saveBills($affair, $billsDe, $billsFr);
            $this->saveRelations($affair, $related);
            $this->saveRapporteurs($affair, $rapporteurs, $bills);

            return $affair->refresh();
        });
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
