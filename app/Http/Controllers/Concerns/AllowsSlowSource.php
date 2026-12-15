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
}
