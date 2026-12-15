<?php

namespace App\Http\Controllers\Affairs;

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\OurPosition;
use App\Enums\VoteKind;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AffairPresenter;
use App\Models\Affair;
use App\Models\Parliament\OfficialBill;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Planned votes of an affair (PLAN.md §4.2 votes). Tallies come in Phase 4.
 */
class VoteController extends Controller
{
    public function create(Workspace $workspace, Affair $affair): Response
    {
        Gate::authorize('create', Vote::class);

        return $this->form($affair, null);
    }

    public function store(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('create', Vote::class);

        $validated = $this->validated($request, $affair);

        /** @var User $user */
        $user = $request->user();

        $vote = new Vote($validated);
        $vote->workspace_id = $workspace->id;
        $vote->affair_id = $affair->id;
        $vote->created_by = $user->id;
        $vote->position = (int) $affair->votes()->max('position') + 1;
        $vote->save();
        $affair->touch();

        Audit::log('vote.created', $vote, ['affair_id' => $affair->id, 'council' => $vote->council->value], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.votes.created')]);

        return to_route('workspaces.affairs.show', [$workspace, $affair]);
    }

    public function edit(Workspace $workspace, Affair $affair, Vote $vote): Response
    {
        Gate::authorize('update', $vote);

        return $this->form($affair, $vote);
    }

    public function update(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('update', $vote);

        $validated = $this->validated($request, $affair);

        // The scenarios are frozen with this council and roster (D-076).
        if ($vote->official_vote_id !== null) {
            $errors = array_filter([
                'council' => $validated['council'] !== $vote->council->value,
                'roster_date' => CarbonImmutable::parse($validated['roster_date'])->toDateString() !== $vote->roster_date->toDateString(),
            ]);

            if ($errors !== []) {
                throw ValidationException::withMessages(array_map(fn () => __('results.vote_fixed'), $errors));
            }
        }

        $vote->update($validated);
        $affair->touch();

        /** @var User $user */
        $user = $request->user();
        Audit::log('vote.updated', $vote, [], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.votes.saved')]);

        return to_route('workspaces.affairs.show', [$workspace, $affair]);
    }

    public function destroy(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('delete', $vote);

        $vote->delete();

        /** @var User $user */
        $user = $request->user();
        Audit::log('vote.deleted', $vote, ['title' => $vote->title], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.votes.deleted')]);

        return back();
    }

    /**
     * Move a vote one place up or down in the affair's order.
     */
    public function move(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('update', $vote);

        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        DB::transaction(function () use ($affair, $vote, $direction) {
            $ids = $affair->votes()->pluck('id')->all();
            $index = array_search($vote->id, $ids, true);

            if (! is_int($index)) {
                return;
            }

            $swap = $direction === 'up' ? $index - 1 : $index + 1;

            if (! isset($ids[$swap])) {
                return;
            }

            [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];

            foreach ($ids as $position => $id) {
                Vote::query()->whereKey($id)->update(['position' => $position + 1]);
            }
        });

        return back();
    }

    private function form(Affair $affair, ?Vote $vote): Response
    {
        $affair->loadMissing('officialAffair.bills');

        return Inertia::render('votes/Form', [
            'affair' => ['id' => $affair->id, 'title' => $affair->title, 'shortNumber' => $affair->short_number],
            'vote' => $vote === null ? null : AffairPresenter::vote($vote),
            'options' => [
                'councils' => Council::options(),
                'kinds' => VoteKind::options(),
                'positions' => OurPosition::options(),
                'majorityRules' => MajorityRule::options(),
                'bills' => ($affair->officialAffair->bills ?? collect())
                    ->map(fn (OfficialBill $bill) => ['id' => $bill->id, 'label' => trim("{$bill->number} {$bill->title_de}")])
                    ->values(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Affair $affair): array
    {
        $validated = $request->validate([
            'council' => ['required', Rule::enum(Council::class)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'kind' => ['required', Rule::enum(VoteKind::class)],
            'official_bill_id' => ['nullable', 'integer', Rule::exists(OfficialBill::class, 'id')->where('official_affair_id', $affair->official_affair_id ?? 0)],
            'planned_date' => ['nullable', 'date'],
            'roster_date' => ['nullable', 'date'],
            'our_position' => ['required', Rule::enum(OurPosition::class)],
            'majority_rule' => ['required', Rule::enum(MajorityRule::class)],
        ]);

        $validated['roster_date'] ??= Vote::defaultRosterDate($validated['planned_date'] ?? null);

        return $validated;
    }
}
