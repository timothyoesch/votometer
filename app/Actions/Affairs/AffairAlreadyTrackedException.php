<?php

namespace App\Actions\Affairs;

use App\Models\Affair;
use RuntimeException;

class AffairAlreadyTrackedException extends RuntimeException
{
    public function __construct(public readonly Affair $affair)
    {
        parent::__construct("Affair {$affair->short_number} is already tracked in this workspace.");
    }
}
