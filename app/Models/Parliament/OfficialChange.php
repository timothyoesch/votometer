<?php

namespace App\Models\Parliament;

use App\Enums\OfficialChangeKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One change of an affair's official data, found by an import or the sync
 * (D-094). Global: it holds public data only.
 *
 * @property int $id
 * @property int $official_affair_id
 * @property OfficialChangeKind $kind
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property array<string, mixed>|null $old
 * @property array<string, mixed>|null $new
 * @property CarbonImmutable|null $occurred_on
 * @property CarbonImmutable $detected_at
 */
class OfficialChange extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => OfficialChangeKind::class,
            'old' => 'array',
            'new' => 'array',
            'occurred_on' => 'immutable_date',
            'detected_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<OfficialAffair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(OfficialAffair::class, 'official_affair_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * One line for the «Verlauf (offizielle Daten)», in German.
     */
    public function summary(): string
    {
        $old = $this->old ?? [];
        $new = $this->new ?? [];
        $key = "parliament.changes.summaries.{$this->kind->value}";

        return match ($this->kind) {
            OfficialChangeKind::Status => __($key, ['old' => $old['status'] ?? '–', 'new' => $new['status'] ?? '–']),
            OfficialChangeKind::Title => __($key, ['old' => $old['title'] ?? '–', 'new' => $new['title'] ?? '–']),
            OfficialChangeKind::Texts => __($key, ['fields' => implode(', ', array_map(
                fn (string $field) => __("parliament.changes.texts.{$field}"),
                $new['fields'] ?? [],
            ))]),
            OfficialChangeKind::Bills => self::billSummary($new),
            OfficialChangeKind::Resolution => __($key, [
                'body' => $new['body'] ?? '–',
                'bill' => isset($new['bill']) ? " ({$new['bill']})" : '',
                'text' => $new['text'] ?? '–',
            ]),
            OfficialChangeKind::Result => __($key, [
                'council' => $new['council'] ?? '–',
                'subject' => $new['subject'] ?? '–',
                'yes' => $new['yes'] ?? '?',
                'no' => $new['no'] ?? '?',
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $new
     */
    private static function billSummary(array $new): string
    {
        $parts = [];

        foreach (['added', 'removed', 'renamed'] as $what) {
            $bills = $new[$what] ?? [];

            if ($bills !== []) {
                $parts[] = __("parliament.changes.bills.{$what}", [
                    'bills' => implode(', ', array_map(fn (array $b) => trim("{$b['number']} {$b['title']}"), $bills)),
                ]);
            }
        }

        return implode(' ', $parts);
    }
}
