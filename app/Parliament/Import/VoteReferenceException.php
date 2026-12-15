<?php

namespace App\Parliament\Import;

use RuntimeException;

/**
 * The pasted text doesn't point to one vote. The message is German and says
 * what was understood and what to do.
 */
class VoteReferenceException extends RuntimeException
{
    /**
     * @param  string  $reason  key in lang/de/results.php under "reference"
     * @param  array<string, string>  $replace
     */
    public function __construct(public readonly string $reason, public readonly array $replace = [])
    {
        parent::__construct(__("results.reference.{$reason}", $replace));
    }
}
