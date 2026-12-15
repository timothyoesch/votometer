<?php

namespace App\Http\Controllers\Affairs;

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Http\Controllers\Concerns\AddsOfficialResults;
use App\Http\Controllers\Concerns\AllowsSlowSource;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;
use App\Models\Result;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Parliament\Import\OfficialVoteCandidate;
use App\Parliament\Import\OfficialVoteFinder;
use App\Parliament\Import\VoteReference;
use App\Parliament\Import\VoteReferenceException;
use App\Tally\OfficialResultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

/**
 * Official results of an affair (D-082): look up, add, edit, delete.
 */
class ResultController extends Controller
{
    use AddsOfficialResults, AllowsSlowSource;

    /**
     * Votes to choose from: those of one council, or the one a pasted text
     * from the Amtliches Bulletin points to (D-083).
     */
    public function candidates(Request $request, Workspace $workspace, Affair $affair, OfficialVoteFinder $finder): JsonResponse
    {
        Gate::authorize('create', [Result::class, $affair]);

        $validated = $request->validate([
            'council' => [Rule::requiredIf(! $request->has('reference')), 'nullable', Rule::enum(Council::class)],
            'reference' => ['nullable', 'string', 'max:5000'],
            'vote' => ['nullable', 'uuid'],
        ], ['reference.max' => __('results.reference.unreadable')]);

        $official = $affair->officialAffair;
        abort_if($official === null, 404);
        $this->allowSlowSource();

        try {
            $candidates = $request->has('reference')
                ? $this->byReference($finder, $official, (string) ($validated['reference'] ?? ''))
                : $finder->forAffair($official, Council::from($validated['council']), isset($validated['vote']) ? $affair->votes()->whereKey($validated['vote'])->first() : null);
        } catch (VoteReferenceException $e) {
            return $this->mistake($e);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => __('results.errors.unavailable'), 'reason' => 'unavailable'], 503);
        }

        $added = $affair->results()->with('officialVote')->get()
            ->mapWithKeys(fn (Result $r) => ["{$r->officialVote->source}:{$r->officialVote->source_id}" => $r->id]);

        return response()->json(['candidates' => array_map(fn (OfficialVoteCandidate $c) => [
            ...$c->toArray(),
            'reference' => $c->registrationNumber === null ? null : "{$official->short_number}/{$c->registrationNumber}",
            'title' => OfficialResultService::defaultTitle($c),
            // Already in this affair.
            'resultId' => $added["{$c->source}:{$c->sourceId}"] ?? null,
        ], $candidates)]);
    }

    public function store(Request $request, Workspace $workspace, Affair $affair, OfficialResultService $results): RedirectResponse
    {
        Gate::authorize('create', [Result::class, $affair]);

        $validated = $request->validate([
            'council' => ['required', Rule::enum(Council::class)],
            'source_id' => ['required', 'string', 'max:64'],
            'vote_id' => ['nullable', 'uuid', Rule::exists(Vote::class, 'id')->where('affair_id', $affair->id)->whereNull('deleted_at')],
            ...$this->rules(),
        ]);
        $council = Council::from($validated['council']);
        $vote = isset($validated['vote_id']) ? $affair->votes()->whereKey($validated['vote_id'])->firstOrFail() : null;

        if ($vote !== null) {
            Gate::authorize('linkResult', $vote);

            // Before anything is added.
            if ($vote->council !== $council) {
                throw ValidationException::withMessages(['vote_id' => __('results.errors.not_found')]);
            }
        }

        $this->allowSlowSource();
        $user = $this->user($request);
        $result = $this->fromSource(fn () => $results->add($affair, $council, $validated['source_id'], $user, $validated['title'], MajorityRule::from($validated['majority_rule'])));

        if ($vote !== null) {
            $results->link($vote, $result, $user);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __($vote === null ? 'results.added' : 'results.linked')]);

        return $vote === null
            ? to_route('workspaces.affairs.show', [$workspace, $affair])
            : to_route('workspaces.affairs.votes.show', [$workspace, $affair, $vote]);
    }

    public function update(Request $request, Workspace $workspace, Affair $affair, Result $result, OfficialResultService $results): RedirectResponse
    {
        Gate::authorize('update', $result);

        $validated = $request->validate($this->rules());
        $results->update($result, $validated['title'], MajorityRule::from($validated['majority_rule']), $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('results.saved')]);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Affair $affair, Result $result, OfficialResultService $results): RedirectResponse
    {
        Gate::authorize('delete', $result);

        $results->delete($result, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('results.deleted')]);

        return to_route('workspaces.affairs.show', [$workspace, $affair]);
    }

    /**
     * @return list<OfficialVoteCandidate>
     *
     * @throws VoteReferenceException
     */
    private function byReference(OfficialVoteFinder $finder, OfficialAffair $official, string $text): array
    {
        $reference = VoteReference::parse($text);

        if ($reference->shortNumber !== null && $reference->shortNumber !== $official->short_number) {
            $tracked = Affair::query()->where('short_number', $reference->shortNumber)->exists();

            throw new VoteReferenceException($tracked ? 'other_affair' : 'unknown_affair', [
                'reference' => $reference->label(), 'other' => $reference->shortNumber, 'affair' => $official->short_number,
            ]);
        }

        return $finder->byNumber($official, $reference->number, $reference->council)
            ?: throw new VoteReferenceException('not_found', ['affair' => $official->short_number, 'number' => $reference->number]);
    }

    /**
     * What is wrong with the pasted text, with the way to the right affair if
     * the workspace tracks it.
     */
    private function mistake(VoteReferenceException $e): JsonResponse
    {
        $other = $e->reason === 'other_affair' ? Affair::query()->where('short_number', $e->replace['other'])->first() : null;

        return response()->json([
            'message' => $e->getMessage(),
            'reason' => $e->reason,
            'affair' => $other === null ? null : ['id' => $other->id, 'shortNumber' => $other->short_number, 'title' => $other->title],
        ], 422);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'majority_rule' => ['required', Rule::enum(MajorityRule::class)],
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
