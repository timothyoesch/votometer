<?php

namespace App\Http\Controllers\Concerns;

/**
 * For requests that ask the parliament services. Their first answer can be
 * slow; with PHP's default limit of 30 s the page would die instead of
 * finishing or showing our message.
 */
trait AllowsSlowSource
{
    private function allowSlowSource(): void
    {
        set_time_limit(240);
    }

    /**
     * For lookups that somebody waits for: one attempt with a limit, instead
     * of the sync's three attempts of a minute each. A first answer can take
     * 16 s, so it can't be much shorter.
     */
    private function allowOnlyBriefWait(): void
    {
        $this->allowSlowSource();
        config(['votometer.parliament.timeout' => 25, 'votometer.parliament.retries' => 1]);
    }
}
