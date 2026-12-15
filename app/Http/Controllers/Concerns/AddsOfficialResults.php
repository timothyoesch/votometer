<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Result;
use App\Parliament\Import\OfficialVoteImportException;
use Closure;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Turns what can go wrong while a result is imported into form errors.
 */
trait AddsOfficialResults
{
    /**
     * @param  Closure(): Result  $add
     */
    private function fromSource(Closure $add): Result
    {
        try {
            return $add();
        } catch (OfficialVoteImportException $e) {
            throw ValidationException::withMessages(['source_id' => $e->getMessage()]);
        } catch (RuntimeException $e) {
            report($e);

            throw ValidationException::withMessages(['source_id' => __('results.errors.unavailable')]);
        }
    }
}
