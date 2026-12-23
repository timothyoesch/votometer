<?php

namespace App\Http\Presenters;

use App\Committees\CommitteeVisibility;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\Label;
use App\Models\Parliament\OfficialAffairRelation;
use App\Models\Parliament\Rapporteur;
use App\Models\Parliament\Topic;
use App\Models\Result;
use App\Models\Vote;
use Illuminate\Support\Collection;

/**
 * Shapes affairs, votes, documents and labels for the Inertia pages.
 */
class AffairPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function listItem(Affair $affair, ?Vote $next = null): array
    {
        return [
            'id' => $affair->id,
            'shortNumber' => $affair->short_number,
            'title' => $affair->title,
            'type' => $affair->businessType->abbreviation_de ?? $affair->businessType?->name_de,
            'status' => $affair->status,
            'imported' => $affair->isImported(),
            'labels' => $affair->labels->map(self::label(...))->values()->all(),
            'topics' => $affair->topics->map(self::topic(...))->values()->all(),
            'nextVote' => $next !== null ? [
                'id' => $next->id,
                'title' => $next->title,
                'council' => $next->council->value,
                'plannedDate' => $next->planned_date?->toDateString(),
            ] : null,
            'updatedAt' => $affair->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Affair $affair): array
    {
        $official = $affair->officialAffair;

        return [
            ...self::listItem($affair),
            'typeName' => $affair->businessType?->name_de,
            'businessTypeId' => $affair->business_type_id,
            'statusDate' => $affair->status_date?->toDateString(),
            'submissionDate' => $affair->submission_date?->toDateString(),
            // The pinned text document (D-098).
            'briefing' => ($briefing = $affair->documents->first(fn (AffairDocument $d) => $d->is_briefing)) === null ? null : [
                'id' => $briefing->id,
                'title' => $briefing->title,
                'html' => $briefing->body_html ?? '',
            ],
            'curiaVistaUrl' => $affair->curiaVistaUrl(),
            'official' => $official === null ? null : [
                'submittedBy' => $official->submitted_by,
                'submissionCouncil' => $official->submission_council?->value,
                'firstCouncil' => $official->first_council?->value,
                'department' => $official->responsible_department,
                // No «synced at»: it would show that another workspace tracks the affair (D-094).
                'texts' => [
                    'submitted' => $official->submitted_text,
                    'reason' => $official->reason_text,
                    'councilResponse' => $official->federal_council_response_text,
                    'councilProposal' => $official->federal_council_proposal_text,
                    'councilProposalDate' => $official->federal_council_proposal_date?->toDateString(),
                    'initialSituation' => $official->initial_situation,
                ],
                'bills' => $official->bills->map(fn ($bill) => [
                    'id' => $bill->id,
                    'number' => $bill->number,
                    'title' => $bill->title_de,
                ])->values()->all(),
                'rapporteurs' => $official->rapporteurs->map(fn (Rapporteur $r) => [
                    'name' => $r->person->full_name ?? "#{$r->person_number}",
                    'bill' => $r->bill?->number,
                ])->values()->all(),
            ],
            'documents' => $affair->documents->map(self::document(...))->values()->all(),
            'votes' => $affair->votes->map(self::vote(...))->values()->all(),
            // The newest first.
            'results' => $affair->results->sortByDesc(fn (Result $r) => $r->officialVote->voted_at)
                ->map(fn (Result $r) => ResultPresenter::item($r, $affair))->values()->all(),
        ];
    }

    /**
     * Related affairs, with a link if the workspace tracks them.
     *
     * @param  Collection<int, OfficialAffairRelation>  $relations
     * @param  Collection<string, string>  $tracked  short number => affair id
     * @return list<array<string, mixed>>
     */
    public static function relations(Collection $relations, Collection $tracked): array
    {
        return array_values($relations->map(fn (OfficialAffairRelation $r) => [
            'shortNumber' => $r->related_short_number,
            'title' => $r->related_title,
            'type' => $r->related_type_abbreviation ?? $r->relation_type,
            'affairId' => $tracked[$r->related_short_number] ?? null,
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    public static function vote(Vote $vote): array
    {
        return [
            'id' => $vote->id,
            'council' => $vote->council->value,
            'type' => $vote->type->value,
            'typeLabel' => $vote->type->label(),
            'status' => $vote->status->value,
            'statusLabel' => $vote->status->label(),
            'title' => $vote->title,
            'description' => $vote->description,
            // Antrag (D-101)
            'author' => $vote->author === null ? null : ['id' => $vote->author->id, 'name' => $vote->author->full_name],
            'submittedOn' => $vote->submitted_on?->toDateString(),
            'textJson' => $vote->text_json,
            'textHtml' => $vote->text_html,
            'kind' => $vote->kind->value,
            'kindLabel' => $vote->kind->label(),
            'officialBillId' => $vote->official_bill_id,
            'billNumber' => $vote->officialBill?->number,
            'plannedDate' => $vote->planned_date?->toDateString(),
            'rosterDate' => $vote->roster_date->toDateString(),
            'ourPosition' => $vote->our_position->value,
            'majorityRule' => $vote->majority_rule->value,
            'majorityRuleLabel' => $vote->majority_rule->label(),
            'position' => $vote->position,
            'result' => $vote->result === null ? null : ResultPresenter::summary($vote, $vote->result->officialVote),
            // Kommissions-Entscheid (D-103): who decides and who sees it.
            'committee' => $vote->committee === null ? null : [
                'id' => $vote->committee->id,
                'abbreviation' => $vote->committee->abbreviation ?? $vote->committee->name_de,
                'name' => $vote->committee->name_de,
                'circles' => CommitteeVisibility::circleNames($vote),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function document(AffairDocument $document): array
    {
        $file = $document->file();

        return [
            'id' => $document->id,
            'kind' => $document->kind->value,
            'kindLabel' => $document->kind->label(),
            'title' => $document->title,
            'url' => $document->url,
            'file' => $file === null ? null : ['name' => $file->file_name, 'size' => $file->size],
            'isText' => $document->isText(),
            'isBriefing' => $document->is_briefing,
            'createdAt' => $document->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{id: string, name: string, color: string}
     */
    public static function label(Label $label): array
    {
        return ['id' => $label->id, 'name' => $label->name, 'color' => $label->color];
    }

    /**
     * @return array{id: int, name: string}
     */
    public static function topic(Topic $topic): array
    {
        return ['id' => $topic->id, 'name' => $topic->name_de];
    }

    /**
     * An affair as an option of a searchable select: «21.426 Title».
     *
     * @return array{value: string, label: string}
     */
    public static function option(Affair $affair): array
    {
        return ['value' => $affair->id, 'label' => trim(($affair->short_number ?? '').' '.$affair->title)];
    }
}
