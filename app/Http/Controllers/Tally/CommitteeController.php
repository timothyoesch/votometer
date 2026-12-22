<?php

namespace App\Http\Controllers\Tally;

use App\Enums\VoteStatus;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoteSubstitution;
use App\Models\Workspace;
use App\Support\Audit;
use App\Tally\ScenarioRoster;
use App\Tally\VoteRosters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A Kommissions-Entscheid's roster and result (D-106): substitutes, who
 * presides, and the official totals. Never individual votes (D-090 rule 3).
 */
class CommitteeController extends Controller
{
    public function __construct(
        private readonly VoteRosters $rosters,
        private readonly ScenarioRoster $scenarioRoster,
    ) {}

    /**
     * «X wird vertreten durch Y».
     */
    public function storeSubstitution(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('manageCommittee', $vote);

        $data = $request->validate([
            'person_id' => ['required', 'integer'],
            'substitute_person_id' => ['required', 'integer', 'different:person_id'],
        ]);

        $roster = $this->rosters->for($vote);
        $absentable = array_diff($roster->personIds(), array_keys($roster->substitutes));
        if (! in_array((int) $data['person_id'], $absentable, true)) {
            throw ValidationException::withMessages(['person_id' => __('committees.errors.not_member')]);
        }
        if (! $this->rosters->substituteCandidates($vote)->contains('person_id', (int) $data['substitute_person_id'])) {
            throw ValidationException::withMessages(['substitute_person_id' => __('committees.errors.substitute_not_allowed')]);
        }

        $substitution = new VoteSubstitution($data);
        $substitution->workspace_id = $vote->workspace_id;
        $substitution->vote_id = $vote->id;
        $substitution->created_by = $this->user($request)->id;
        $substitution->save();

        $this->changed($vote, 'vote.substitution_added', $data, $request);

        return back();
    }

    public function destroySubstitution(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('manageCommittee', $vote);

        $personId = (int) $request->validate(['person_id' => ['required', 'integer']])['person_id'];
        $substitution = $vote->substitutions()->where('person_id', $personId)->firstOrFail();
        $substitution->delete();

        $this->changed($vote, 'vote.substitution_removed', ['person_id' => $personId, 'substitute_person_id' => $substitution->substitute_person_id], $request);

        return back();
    }

    /**
     * Who presides, if not the chair (empty: the chair again).
     */
    public function presiding(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('manageCommittee', $vote);

        $id = $request->validate(['presiding_person_id' => ['nullable', 'integer']])['presiding_person_id'] ?? null;

        if ($id !== null && ! in_array((int) $id, $this->rosters->for($vote)->personIds(), true)) {
            throw ValidationException::withMessages(['presiding_person_id' => __('committees.errors.not_member')]);
        }

        $vote->forceFill(['presiding_person_id' => $id])->save();
        Audit::log('vote.presiding_changed', $vote, ['person_id' => $id], $this->user($request));

        return back();
    }

    /**
     * The official totals; the outcome only where they can't tell it, on a
     * tie broken by the chair. Freezes the scenarios like a council result.
     */
    public function updateResult(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('enterCommitteeResult', $vote);

        $size = $this->rosters->for($vote)->size;
        $data = $request->validate([
            'yes' => ['required', 'integer', 'min:0', 'max:'.$size],
            'no' => ['required', 'integer', 'min:0', 'max:'.$size],
            'abstain' => ['required', 'integer', 'min:0', 'max:'.$size],
            'outcome' => ['nullable', Rule::in(['accepted', 'rejected'])],
        ]);

        if ($size < $data['yes'] + $data['no'] + $data['abstain']) {
            throw ValidationException::withMessages(['yes' => __('committees.errors.too_many', ['size' => $size])]);
        }

        $outcome = match (true) {
            $data['yes'] > $data['no'] => 'accepted',
            $data['yes'] < $data['no'] => 'rejected',
            default => $data['outcome'] ?? throw ValidationException::withMessages(['outcome' => __('committees.errors.outcome_on_tie')]),
        };

        // Bring every scenario up to date once more; from now on they stay as they are.
        if (! $vote->hasResult()) {
            foreach ($vote->scenarios()->get() as $scenario) {
                $this->scenarioRoster->sync($scenario, $vote);
            }
        }

        DB::transaction(function () use ($vote, $data, $outcome) {
            Vote::query()->whereKey($vote->id)->lockForUpdate()->firstOrFail();
            Scenario::query()->where('vote_id', $vote->id)->orderBy('id')->lockForUpdate()->get();

            $vote->forceFill([
                'committee_yes' => $data['yes'],
                'committee_no' => $data['no'],
                'committee_abstain' => $data['abstain'],
                'committee_outcome' => $outcome,
            ])->save();
        });

        Audit::log('vote.committee_result_entered', $vote, [], $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('committees.result_saved')]);

        return back();
    }

    public function destroyResult(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('enterCommitteeResult', $vote);

        // Back to where it stood before the decision (D-101).
        $status = $vote->isAntrag() && $vote->submitted_on !== null ? VoteStatus::Eingereicht : VoteStatus::Geplant;
        $vote->forceFill([
            'committee_yes' => null, 'committee_no' => null, 'committee_abstain' => null, 'committee_outcome' => null,
            'status' => $status,
        ])->save();

        Audit::log('vote.committee_result_removed', $vote, [], $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('committees.result_removed')]);

        return back();
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function changed(Vote $vote, string $event, array $properties, Request $request): void
    {
        foreach ($vote->scenarios()->get() as $scenario) {
            $this->scenarioRoster->sync($scenario, $vote);
        }

        Audit::log($event, $vote, $properties, $this->user($request));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
