<?php

namespace App\Http\Controllers\Results;

use App\Actions\Results\ImportResult;
use App\Actions\Results\ManualAffairException;
use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Http\Controllers\Concerns\AllowsSlowSource;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Result;
use App\Models\User;
use App\Models\Workspace;
use App\Parliament\Import\AffairNotFoundException;
use App\Parliament\Import\OfficialAffairImporter;
use App\Parliament\Import\OfficialVoteImportException;
use App\Parliament\Import\ResultLookup;
use App\Parliament\Import\VoteReferenceException;
use App\Tally\OfficialResultService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * «Resultate»: all official results of the workspace, and «Resultat
 * importieren» without opening the affair first (D-095).
 */
class WorkspaceResultController extends Controller
{
    use AllowsSlowSource;

    private const PER_PAGE = 25;

    public function index(Request $request, Workspace $workspace): Response
    {
        Gate::authorize('viewAny', Affair::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'council' => ['nullable', Rule::enum(Council::class)],
        ]);

        $results = Result::query()
            ->select('results.*')
            ->join('official_votes', 'official_votes.id', '=', 'results.official_vote_id')
            ->with(['affair', 'officialVote'])
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->where(fn (Builder $q) => $q
                ->whereLike('results.title', "%{$term}%")
                ->orWhereHas('affair', fn (Builder $a) => $a->whereLike('title', "%{$term}%")->orWhereLike('short_number', "%{$term}%"))))
            ->when($filters['council'] ?? null, fn (Builder $q, string $council) => $q->where('official_votes.council', $council))
            ->orderByDesc('official_votes.voted_at')
            ->orderBy('results.title')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('results/Index', [
            'results' => $results->through(fn (Result $result) => [
                'id' => $result->id,
                'title' => $result->title,
                'council' => $result->officialVote->council->value,
                'votedAt' => $result->officialVote->voted_at?->toIso8601String(),
                'yes' => $result->officialVote->yes_count,
                'no' => $result->officialVote->no_count,
                'abstain' => $result->officialVote->abstain_count,
                'outcome' => $result->officialVote->outcome($result->majority_rule),
                'affair' => ['id' => $result->affair->id, 'title' => $result->affair->title, 'shortNumber' => $result->affair->short_number],
            ]),
            'filters' => (object) $filters,
            'options' => ['councils' => Council::options()],
            'can' => ['import' => Gate::allows('create', Affair::class)],
        ]);
    }

    public function create(Workspace $workspace): Response
    {
        Gate::authorize('create', Affair::class);

        return Inertia::render('results/Import', [
            'options' => ['councils' => Council::options(), 'majorityRules' => MajorityRule::options()],
        ]);
    }

    /**
     * What a pasted reference points to. POST, because people paste whole
     * passages.
     */
    public function lookup(Request $request, Workspace $workspace, ResultLookup $lookup): JsonResponse
    {
        Gate::authorize('create', Affair::class);

        $validated = $request->validate([
            'reference' => ['nullable', 'string', 'max:20000'],
            'short_number' => ['nullable', 'string', 'max:20'],
        ], ['reference.*' => __('results.reference.unreadable')]);

        $this->allowOnlyBriefWait();

        try {
            $found = $lookup->find((string) ($validated['reference'] ?? ''), $validated['short_number'] ?? null);
        } catch (VoteReferenceException $e) {
            return response()->json(['message' => $e->getMessage(), 'reason' => $e->reason], 422);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => __('results.errors.unavailable'), 'reason' => 'unavailable'], 503);
        }

        // What the workspace has already: the affair, and maybe the result.
        $affairs = Affair::query()->whereIn('short_number', array_column($found, 'shortNumber'))
            ->with('results.officialVote')->get()->keyBy('short_number');

        return response()->json(['candidates' => array_map(function (array $entry) use ($affairs) {
            $candidate = $entry['candidate'];
            $affair = $affairs->get($entry['shortNumber']);
            $result = $affair?->results->first(fn (Result $r) => $r->officialVote->source === $candidate->source && $r->officialVote->source_id === $candidate->sourceId);

            return [
                ...$candidate->toArray(),
                'reference' => $candidate->registrationNumber === null ? null : "{$entry['shortNumber']}/{$candidate->registrationNumber}",
                'title' => OfficialResultService::defaultTitle($candidate),
                'majorityRule' => OfficialResultService::suggestedRule($candidate)->value,
                'resultId' => $result?->id,
                'affair' => [
                    'id' => $affair?->id,
                    'shortNumber' => $entry['shortNumber'],
                    'title' => $affair->title ?? $entry['affairTitle'],
                    // Entered by hand: can't have results.
                    'manual' => $affair !== null && ! $affair->isImported(),
                ],
            ];
        }, $found)]);
    }

    public function store(Request $request, Workspace $workspace, ImportResult $import): RedirectResponse
    {
        Gate::authorize('create', Affair::class);

        $validated = $request->validate([
            'short_number' => ['required', 'string', 'regex:'.OfficialAffairImporter::SHORT_NUMBER_PATTERN],
            'council' => ['required', Rule::enum(Council::class)],
            'source_id' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            'majority_rule' => ['required', Rule::enum(MajorityRule::class)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->allowSlowSource();

        try {
            ['result' => $result, 'affairImported' => $affairImported] = $import->handle(
                $workspace, $user, $validated['short_number'], Council::from($validated['council']),
                $validated['source_id'], trim($validated['title']), MajorityRule::from($validated['majority_rule']),
            );
        } catch (ManualAffairException|OfficialVoteImportException $e) {
            throw ValidationException::withMessages(['source_id' => $e->getMessage()]);
        } catch (AffairNotFoundException) {
            throw ValidationException::withMessages(['source_id' => __('affairs.import.not_found', ['number' => $validated['short_number']])]);
        } catch (RuntimeException $e) {
            report($e);

            throw ValidationException::withMessages(['source_id' => __('results.errors.unavailable')]);
        }

        $message = $affairImported
            ? __('results.import.done_with_affair', ['number' => $validated['short_number']])
            : ($result->wasRecentlyCreated ? __('results.import.done') : __('results.import.already_added', ['number' => $validated['short_number']]));
        Inertia::flash('toast', ['type' => $result->wasRecentlyCreated ? 'success' : 'info', 'message' => $message]);

        return to_route('workspaces.affairs.results.show', [$workspace, $result->affair_id, $result]);
    }
}
