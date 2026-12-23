<?php

namespace App\Parliament;

use App\Enums\Council;
use App\Models\Parliament\SeatAssignment;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Who sat where on a given day (D-097). Scenarios use the roster day,
 * results the day of the vote.
 */
class SeatHistory
{
    /**
     * @return array<int, int> person id => seat number
     */
    public function on(Council $council, DateTimeInterface|string $day): array
    {
        /** @var array<int, int> $seats */
        $seats = SeatAssignment::query()
            ->where('council', $council)
            ->activeOn($day)
            ->orderBy('start_date')
            ->pluck('seat_number', 'person_id')
            ->all();

        return $seats;
    }

    /**
     * Records today's seats of a council. An unchanged seat is not touched. A
     * changed or vacated one ends yesterday, and the new one starts today; a
     * member's first seat in a mandate starts with the mandate.
     *
     * @param  array<int, array{seat: int, mandate_start: CarbonImmutable}>  $today  person id => seat
     * @return array{opened: int, closed: int}
     */
    public function record(Council $council, array $today, CarbonImmutable $day): array
    {
        $day = $day->startOfDay();
        $startsHistory = ! SeatAssignment::query()->where('council', $council)->exists();
        $open = SeatAssignment::query()->where('council', $council)->whereNull('end_date')->get();
        $kept = [];
        $closed = 0;

        foreach ($open as $row) {
            if (($today[$row->person_id]['seat'] ?? null) === $row->seat_number && ! isset($kept[$row->person_id])) {
                $kept[$row->person_id] = true;

                continue;
            }

            // Seen and changed again on the same day: it never was.
            $row->start_date->gte($day) ? $row->delete() : $row->update(['end_date' => $day->subDay()]);
            $closed++;
        }

        $opened = 0;

        foreach ($today as $personId => ['seat' => $seat, 'mandate_start' => $mandateStart]) {
            if (isset($kept[$personId])) {
                continue;
            }

            $hadSeat = SeatAssignment::query()
                ->where('council', $council)
                ->where('person_id', $personId)
                ->where('end_date', '>=', $mandateStart->toDateString())
                ->exists();

            SeatAssignment::query()->create([
                'person_id' => $personId,
                'council' => $council,
                'seat_number' => $seat,
                'start_date' => $hadSeat ? $day : $mandateStart->min($day),
                'backfilled' => ! $hadSeat && $startsHistory,
            ]);
            $opened++;
        }

        return ['opened' => $opened, 'closed' => $closed];
    }
}
