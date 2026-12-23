<?php

namespace App\Http\Presenters\Public;

use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialBill;
use App\Models\Parliament\OfficialResolution;
use App\Models\Parliament\Rapporteur;

/**
 * A Geschäft on the public pages (D-109): official tables only.
 */
class PublicAffairPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function detail(OfficialAffair $affair): array
    {
        $affair->loadMissing(['businessType', 'bills', 'rapporteurs.person', 'rapporteurs.bill', 'resolutions.bill']);

        return [
            'shortNumber' => $affair->short_number,
            'title' => $affair->title_de,
            'type' => $affair->businessType?->name_de,
            'status' => $affair->status,
            'statusDate' => $affair->status_date?->toDateString(),
            'submissionDate' => $affair->submission_date?->toDateString(),
            'submittedBy' => $affair->submitted_by,
            'submissionCouncil' => $affair->submission_council?->value,
            'firstCouncil' => $affair->first_council?->value,
            'department' => $affair->responsible_department,
            'texts' => [
                'submitted' => $affair->submitted_text,
                'reason' => $affair->reason_text,
                'councilResponse' => $affair->federal_council_response_text,
                'councilProposal' => $affair->federal_council_proposal_text,
                'councilProposalDate' => $affair->federal_council_proposal_date?->toDateString(),
                'initialSituation' => $affair->initial_situation,
            ],
            'bills' => array_values($affair->bills->map(fn (OfficialBill $bill) => ['number' => $bill->number, 'title' => $bill->title_de])->all()),
            'rapporteurs' => array_values($affair->rapporteurs->map(fn (Rapporteur $r) => [
                'name' => $r->person->full_name ?? "#{$r->person_number}",
                'personNumber' => $r->person_number,
                'bill' => $r->bill?->number,
            ])->all()),
            // The official Verlauf: decisions of the councils and committees, newest first.
            'verlauf' => array_values($affair->resolutions->sortByDesc('resolution_date')->map(fn (OfficialResolution $r) => [
                'date' => $r->resolution_date->toDateString(),
                'body' => $r->body(),
                'bill' => $r->bill?->number,
                'text' => $r->text,
            ])->all()),
            'curiaVistaUrl' => "https://www.parlament.ch/de/ratsbetrieb/suche-curia-vista/geschaeft?AffairId={$affair->parl_business_id}",
        ];
    }
}
