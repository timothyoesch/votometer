<?php

namespace App\Parliament\Sync;

use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use App\Parliament\Data\PersonData;
use App\Parliament\OpenParlDataClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sets the language of members (D-048), in this order:
 * 1. OData Person.NativeLanguage (almost always empty, issue #2)
 * 2. OpenParlData
 * 3. the canton's language, for monolingual cantons
 * A language set by an admin in Filament is never overwritten.
 */
class LanguageSync
{
    public function __construct(private readonly OpenParlDataClient $openParlData) {}

    /**
     * @return array<string, int|string>
     */
    public function run(CarbonImmutable $today): array
    {
        $stats = ['odata' => 0, 'openparldata' => 0, 'canton' => 0, 'admin' => 0, 'unknown' => 0];

        try {
            $fromOpenParlData = $this->openParlData->activeFederalPersons()
                ->mapWithKeys(fn (array $p) => [(int) $p['external_id'] => PersonData::language($p['language'] ?? null)])
                ->filter()
                ->all();
            $openParlDataOk = true;
        } catch (Throwable $e) {
            // Not fatal: keep the languages we already have from OpenParlData.
            report($e);
            $fromOpenParlData = [];
            $openParlDataOk = false;
            $stats['openparldata_error'] = mb_substr($e->getMessage(), 0, 300);
        }

        $cantonLanguage = [];
        foreach ((array) config('votometer.parliament.canton_languages') as $language => $cantons) {
            foreach ($cantons as $canton) {
                $cantonLanguage[$canton] = $language;
            }
        }

        // Canton of each person's latest mandate.
        $cantons = CouncilMembership::query()
            ->join('cantons', 'cantons.id', '=', 'council_memberships.canton_id')
            ->orderBy('council_memberships.start_date')
            ->pluck('cantons.abbreviation', 'council_memberships.person_id');

        $updates = [];

        foreach (Person::query()->select(['id', 'person_number', 'language', 'language_source', 'raw'])->lazyById() as $person) {
            if ($person->language_source === 'admin') {
                $stats['admin']++;

                continue;
            }

            [$language, $source] = match (true) {
                ($odata = PersonData::language($person->raw['NativeLanguage'] ?? null)) !== null => [$odata, 'odata'],
                isset($fromOpenParlData[$person->person_number]) => [$fromOpenParlData[$person->person_number], 'openparldata'],
                ! $openParlDataOk && $person->language_source === 'openparldata' => [$person->language, 'openparldata'],
                isset($cantonLanguage[$cantons[$person->id] ?? '']) => [$cantonLanguage[$cantons[$person->id]], 'canton'],
                default => [null, null],
            };

            $stats[$source ?? 'unknown']++;

            if ($language !== $person->language || $source !== $person->language_source) {
                $updates[] = ['id' => $person->id, 'language' => $language, 'language_source' => $source];
            }
        }

        DB::transaction(function () use ($updates) {
            foreach ($updates as $update) {
                Person::query()->whereKey($update['id'])->update([
                    'language' => $update['language'],
                    'language_source' => $update['language_source'],
                ]);
            }
        });

        $stats['changed'] = count($updates);

        return $stats;
    }
}
