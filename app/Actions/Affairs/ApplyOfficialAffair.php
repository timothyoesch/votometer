<?php

namespace App\Actions\Affairs;

use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;

/**
 * Copies the official fields into a workspace affair (D-042). Summary, labels,
 * documents and votes stay as the workspace set them.
 */
class ApplyOfficialAffair
{
    public function handle(Affair $affair, OfficialAffair $official): Affair
    {
        $affair->official_affair_id = $official->id;
        $affair->short_number = $official->short_number;
        $affair->title = $official->title_de;
        $affair->business_type_id = $official->business_type_id;
        $affair->status = $official->status;
        $affair->status_date = $official->status_date;
        $affair->submission_date = $official->submission_date;
        $affair->save();

        $affair->topics()->sync($official->topics()->pluck('topics.id'));

        return $affair;
    }
}
