<?php

namespace App\Parliament\Sync;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Bulk writes for the sync: idempotent upserts and pruning of rows that no
 * longer exist upstream.
 */
final class Upserter
{
    private const CHUNK = 500;

    /**
     * Pruning stops if the API returned less than this share of the rows we
     * already have: an incomplete response must never wipe our data.
     */
    private const MIN_COMPLETE_RATIO = 0.5;

    /**
     * @param  class-string<Model>  $model
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $uniqueBy
     */
    public static function upsert(string $model, array $rows, array $uniqueBy): int
    {
        if ($rows === []) {
            return 0;
        }

        $update = array_values(array_diff(array_keys($rows[0]), $uniqueBy));

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            $model::query()->upsert($chunk, $uniqueBy, $update);
        }

        return count($rows);
    }

    /**
     * Deletes rows whose $key is not in $keep.
     *
     * @param  class-string<Model>  $model
     * @param  list<int|string>  $keep
     */
    public static function prune(string $model, string $key, array $keep): int
    {
        $existing = $model::query()->pluck($key, 'id');

        if ($existing->isNotEmpty() && count($keep) < $existing->count() * self::MIN_COMPLETE_RATIO) {
            throw new RuntimeException(sprintf(
                'Refusing to prune %s: the API returned %d rows, we have %d. The response looks incomplete.',
                class_basename($model), count($keep), $existing->count(),
            ));
        }

        $keepSet = array_flip(array_map('strval', $keep));
        $stale = $existing->filter(fn ($value) => ! isset($keepSet[(string) $value]))->keys();

        foreach ($stale->chunk(self::CHUNK) as $ids) {
            $model::query()->whereKey($ids->all())->delete();
        }

        return $stale->count();
    }
}
