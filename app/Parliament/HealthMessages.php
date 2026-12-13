<?php

namespace App\Parliament;

use Carbon\CarbonImmutable;

/**
 * Turns the stored roster report (RosterHealthCheck) into German sentences.
 */
class HealthMessages
{
    /**
     * @param  array<string, mixed>  $message  ['code' => ..., ...params]
     */
    public static function message(array $message): string
    {
        $params = $message;
        unset($params['code']);

        if (isset($params['council'])) {
            $params['council'] = __("parliament.councils.{$params['council']}");
        }

        return __('parliament.health.'.$message['code'], $params);
    }

    /**
     * @param  array{canton: string|null, person: string, left_on: string}  $vacancy
     */
    public static function vacancy(array $vacancy): string
    {
        return __('parliament.health.vacancy', [
            'canton' => $vacancy['canton'] ?? '–',
            'person' => $vacancy['person'],
            'left_on' => self::date($vacancy['left_on']),
        ]);
    }

    /**
     * @param  array{type: string, canton: string|null, person: string, date: string}  $change
     */
    public static function upcoming(array $change): string
    {
        return __("parliament.roster.{$change['type']}", [
            'person' => $change['person'],
            'canton' => $change['canton'] ?? '–',
            'date' => self::date($change['date']),
        ]);
    }

    public static function date(string $date): string
    {
        return CarbonImmutable::parse($date)->format('d.m.Y');
    }
}
