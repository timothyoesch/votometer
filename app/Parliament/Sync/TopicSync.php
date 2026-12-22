<?php

namespace App\Parliament\Sync;

use App\Models\Parliament\BusinessType;
use App\Models\Parliament\ParliamentSession;
use App\Models\Parliament\Topic;
use App\Parliament\Data\BusinessTypeData;
use App\Parliament\Data\TopicData;
use App\Parliament\ODataClient;
use Illuminate\Database\Eloquent\Model;

/**
 * Official topics (OData `Tags`) and affair types (`BusinessType`), DE + FR,
 * and the sessions of the last two years (`Session`, D-094).
 */
class TopicSync
{
    public function __construct(private readonly ODataClient $odata) {}

    /**
     * @return array<string, array<string, int>>
     */
    public function run(): array
    {
        return [
            'topics' => $this->sync('Tags', Topic::class, 'parl_tag_id', TopicData::fromOData(...)),
            'business_types' => $this->sync('BusinessType', BusinessType::class, 'parl_id', BusinessTypeData::fromOData(...)),
            'sessions' => $this->sessions(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function sessions(): array
    {
        $since = now()->subYears(2)->format('Y-m-d\TH:i:s');
        $rows = [];

        foreach ($this->odata->rowsIn('Session', 'DE', "StartDate gt datetime'{$since}'") as $row) {
            $start = ODataClient::date($row['StartDate'] ?? null);
            $end = ODataClient::date($row['EndDate'] ?? null);

            if ($start === null || $end === null) {
                continue;
            }

            $rows[] = [
                'parl_id' => (int) $row['ID'],
                'source' => ParliamentSession::SOURCE_ODATA,
                'name' => (string) ODataClient::text($row['SessionName'] ?? $row['ID']),
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
            ];
        }

        return ['fetched' => count($rows), 'upserted' => Upserter::upsert(ParliamentSession::class, $rows, ['parl_id'])];
    }

    /**
     * @param  class-string<Model>  $model
     * @param  callable(array<string, mixed>, array<string, mixed>|null): (TopicData|BusinessTypeData)  $map
     * @return array<string, int>
     */
    private function sync(string $entity, string $model, string $key, callable $map): array
    {
        $de = $this->odata->rowsIn($entity, 'DE')->keyBy('ID')->all();
        $fr = $this->odata->rowsIn($entity, 'FR')->keyBy('ID')->all();

        $rows = [];
        foreach ($de as $id => $row) {
            $rows[] = $map($row, $fr[$id] ?? null)->toRow();
        }

        return [
            'fetched' => count($de),
            'without_french' => count(array_diff_key($de, $fr)),
            'upserted' => Upserter::upsert($model, $rows, [$key]),
        ];
    }
}
