<?php

namespace App\Models\Concerns;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Rows valid from `start_date` to `end_date` (both inclusive, end open if null).
 *
 * The parliament data contains future dates (announced resignations, successors
 * starting next month), so "current" always means "valid today", never
 * "end_date is null".
 *
 * @mixin Model
 */
trait HasPeriod
{
    /**
     * @param  Builder<static>  $query
     */
    public function scopeActiveOn(Builder $query, DateTimeInterface|string $day): void
    {
        static::whereActiveOn($query, $day);
    }

    /**
     * Same as the activeOn scope, for builders whose model type is not known
     * statically (e.g. whereHas callbacks).
     *
     * @param  Builder<*>  $query
     */
    public static function whereActiveOn(Builder $query, DateTimeInterface|string $day): void
    {
        $date = CarbonImmutable::parse($day)->toDateString();
        $model = $query->getModel();

        $query->where($model->qualifyColumn('start_date'), '<=', $date)
            ->where(fn (Builder $q) => $q
                ->whereNull($model->qualifyColumn('end_date'))
                ->orWhere($model->qualifyColumn('end_date'), '>=', $date));
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $this->scopeActiveOn($query, CarbonImmutable::today());
    }

    public function isActiveOn(DateTimeInterface|string $day): bool
    {
        $date = CarbonImmutable::parse($day)->startOfDay();

        return $this->start_date->lte($date) && ($this->end_date === null || $this->end_date->gte($date));
    }
}
