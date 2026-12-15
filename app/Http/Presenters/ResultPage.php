<?php

namespace App\Http\Presenters;

use App\Contracts\Actor;
use App\Enums\MajorityRule;
use App\Models\Affair;
use App\Models\Result;
use App\Models\Vote;
use Illuminate\Support\Facades\Gate;

/**
 * The page of an official result, with or without votes compared with it.
 * For members and for guests of the affair.
 */
class ResultPage
{
    public function __construct(private readonly ResultPresenter $results) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Affair $affair, Result $result, Actor $actor): array
    {
        $official = $result->officialVote;
        $gate = Gate::forUser($actor);

        return [
            'affair' => ['id' => $affair->id, 'title' => $affair->title, 'shortNumber' => $affair->short_number],
            'result' => [
                ...ResultPresenter::item($result, $affair),
                'subject' => $official->subject,
                'meaningYes' => $official->meaning_yes,
                'meaningNo' => $official->meaning_no,
                'source' => $official->source,
                'abstain' => (int) $official->abstain_count,
                'absent' => (int) $official->absent_count,
                'rows' => $this->results->rows($official->votings()->with('person')->get(), $official->council, $official->voted_at ?? now()),
            ],
            'votes' => $result->votes()->orderBy('position')->get()->map(fn (Vote $vote) => ['id' => $vote->id, 'title' => $vote->title])->values(),
            'options' => ['majorityRules' => MajorityRule::options()],
            'can' => ['update' => $gate->allows('update', $result), 'delete' => $gate->allows('delete', $result)],
        ];
    }
}
