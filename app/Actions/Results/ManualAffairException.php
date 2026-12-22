<?php

namespace App\Actions\Results;

use App\Models\Affair;
use RuntimeException;

/**
 * The workspace has the affair, but entered by hand: it can't have results.
 */
class ManualAffairException extends RuntimeException
{
    public function __construct(public readonly Affair $affair)
    {
        parent::__construct(__('results.import.manual_affair', ['number' => $affair->short_number]));
    }
}
