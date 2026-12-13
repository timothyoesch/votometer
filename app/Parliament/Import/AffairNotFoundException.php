<?php

namespace App\Parliament\Import;

use RuntimeException;

class AffairNotFoundException extends RuntimeException
{
    public function __construct(public readonly string $shortNumber)
    {
        parent::__construct("No affair {$shortNumber} in the parliament data.");
    }
}
