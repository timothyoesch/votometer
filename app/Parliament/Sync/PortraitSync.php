<?php

namespace App\Parliament\Sync;

use App\Models\Parliament\Person;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

/**
 * Downloads the 260 px portraits of current and recent members into private
 * storage (D-019). The app serves them itself: browsers never contact
 * parlament.ch, and every place showing them carries the «© ParlCH» credit.
 */
class PortraitSync
{
    public const DISK = 'local';

    /** Download again after this many days, to pick up new photos. */
    private const REFRESH_DAYS = 30;

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * @return array<string, int>
     */
    public function run(CarbonImmutable $today, bool $force = false): array
    {
        $stats = ['candidates' => 0, 'downloaded' => 0, 'missing' => 0, 'failed' => 0, 'skipped_fresh' => 0];
        $since = $today->subDays((int) config('votometer.parliament.vacancy_lookback_days'))->toDateString();
        $delay = (int) config('votometer.parliament.portrait_delay_ms');

        $people = Person::query()
            ->whereNotNull('person_id_code')
            ->whereHas('councilMemberships', fn (Builder $q) => $q
                ->whereNull('end_date')->orWhere('end_date', '>=', $since))
            ->orderBy('id')
            ->get();

        foreach ($people as $person) {
            $stats['candidates']++;

            if (! $force && $person->portrait_path !== null
                && $person->portrait_synced_at?->gt($today->subDays(self::REFRESH_DAYS))) {
                $stats['skipped_fresh']++;

                continue;
            }

            $stats[$this->download($person)]++;

            if ($delay > 0) {
                Sleep::usleep($delay * 1000);
            }
        }

        return $stats;
    }

    /**
     * @return 'downloaded'|'missing'|'failed'
     */
    private function download(Person $person): string
    {
        try {
            $response = $this->http
                ->withUserAgent((string) config('votometer.parliament.user_agent'))
                ->timeout((int) config('votometer.parliament.timeout'))
                ->get((string) $person->portrait_source_url);
        } catch (ConnectionException) {
            return 'failed';
        }

        if ($response->notFound()) {
            $person->forceFill(['portrait_synced_at' => now()])->save();

            return 'missing';
        }

        if (! $response->successful() || ! str_starts_with((string) $response->header('Content-Type'), 'image/jpeg')) {
            return 'failed';
        }

        $path = "portraits/{$person->person_id_code}.jpg";
        Storage::disk(self::DISK)->put($path, $response->body());
        $person->forceFill(['portrait_path' => $path, 'portrait_synced_at' => now()])->save();

        return 'downloaded';
    }
}
