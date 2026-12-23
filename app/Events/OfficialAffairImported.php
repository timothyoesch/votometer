<?php

namespace App\Events;

use App\Models\Parliament\OfficialAffair;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An official affair was fetched from the source and saved, whoever asked:
 * the sync, a workspace import, a Resultat or a public page. The workspace
 * copies follow (D-113).
 */
class OfficialAffairImported
{
    use Dispatchable;

    public function __construct(public readonly OfficialAffair $affair) {}
}
