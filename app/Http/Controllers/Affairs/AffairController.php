<?php

namespace App\Http\Controllers\Affairs;

use App\Actions\Affairs\AffairAlreadyTrackedException;
use App\Actions\Affairs\ImportAffair;
use App\Actions\Affairs\RefreshOfficialAffair;
use App\Enums\Council;
use App\Http\Controllers\Concerns\AllowsSlowSource;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AffairPage;
use App\Http\Presenters\AffairPresenter;
use App\Models\Affair;
use App\Models\Label;
use App\Models\Parliament\BusinessType;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\Topic;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Parliament\Import\AffairNotFoundException;
use App\Parliament\Import\OfficialAffairImporter;
use App\Support\Audit;
use App\Support\TextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class AffairController extends Controller
{
    use AllowsSlowSource;

    private const PER_PAGE = 25;

    /** Affairs per answer of options(). */
    public const OPTIONS = 20;

    /**
     * Affairs to choose from in a searchable select (D-091): without a query
     * the most recently changed, else those matching title or number.
     */
    public function options(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('viewAny', Affair::class);

        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        $affairs = TextSearch::apply(Affair::query(), ['title', 'short_number'], (string) ($validated['q'] ?? ''))
            ->orderByDesc('updated_at')
            ->orderBy('title')
            ->limit(self::OPTIONS)
            ->get(['id', 'title', 'short_number']);

        return response()->json(['options' => $affairs->map(AffairPresenter::option(...))->values()]);
    }

    public function index(Request $request, Workspace $workspace): Response
    {
        Gate::authorize('viewAny', Affair::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'topic' => ['nullable', 'integer'],
            'label' => ['nullable', 'uuid'],
            'type' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:255'],
            'council' => ['nullable', Rule::enum(Council::class)],
        ]);

        $affairs = Affair::query()
            ->select('affairs.*')
            ->withNextVoteId()
            ->with(['businessType', 'labels', 'topics'])
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->where(fn (Builder $q) => $q
                ->whereLike('title', "%{$term}%")
                ->orWhereLike('short_number', "%{$term}%")))
            ->when($filters['topic'] ?? null, fn (Builder $q, int|string $topic) => $q->whereHas('topics', fn (Builder $t) => $t->whereKey($topic)))
            ->when($filters['label'] ?? null, fn (Builder $q, string $label) => $q->whereHas('labels', fn (Builder $l) => $l->whereKey($label)))
            ->when($filters['type'] ?? null, fn (Builder $q, int|string $type) => $q->where('business_type_id', $type))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            // Council: a planned vote there, or the official first council.
            ->when($filters['council'] ?? null, fn (Builder $q, string $council) => $q->where(fn (Builder $q) => $q
                ->whereHas('votes', fn (Builder $v) => $v->where('council', $council))
                ->orWhereHas('officialAffair', fn (Builder $o) => $o->where('first_council', $council))))
            ->orderByDesc('updated_at')
            ->orderBy('title')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $nextVotes = Vote::query()->whereIn('id', $affairs->getCollection()->pluck('next_vote_id')->filter())->get()->keyBy('id');

        return Inertia::render('affairs/Index', [
            'affairs' => $affairs->through(fn (Affair $affair) => AffairPresenter::listItem(
                $affair,
                $nextVotes->get((string) $affair->getAttribute('next_vote_id')),
            )),
            'filters' => (object) $filters,
            'options' => [
                'topics' => Topic::query()->orderBy('name_de')->get()->map(AffairPresenter::topic(...)),
                'labels' => $workspace->labels->map(AffairPresenter::label(...)),
                'types' => $this->typeOptions(),
                'statuses' => Affair::query()->whereNotNull('status')->distinct()->orderBy('status')->pluck('status'),
                'councils' => Council::options(),
            ],
            'can' => [
                'create' => Gate::allows('create', Affair::class),
                // Label picker on each row (editors).
                'labels' => Gate::allows('create', Label::class),
            ],
        ]);
    }

    public function create(Request $request, Workspace $workspace): Response
    {
        Gate::authorize('create', Affair::class);

        $number = $request->query('number');
        $reference = $request->query('reference');

        return Inertia::render('affairs/Create', [
            // From «Resultat hinzufügen», when the pasted result is of an affair nobody tracks yet.
            'number' => is_string($number) ? Str::limit($number, 10, '') : null,
            'reference' => is_string($reference) ? Str::limit($reference, 50, '') : null,
            'options' => $this->formOptions($workspace),
        ]);
    }

    /**
     * «Geschäft importieren: 21.426».
     */
    public function import(Request $request, Workspace $workspace, ImportAffair $import): RedirectResponse
    {
        Gate::authorize('create', Affair::class);

        $validated = $request->validate([
            'short_number' => ['required', 'string', 'regex:'.OfficialAffairImporter::SHORT_NUMBER_PATTERN],
            'reference' => ['nullable', 'string', 'max:50'],
        ], ['short_number.regex' => __('affairs.import.invalid_number')]);

        /** @var User $user */
        $user = $request->user();

        $this->allowSlowSource();

        try {
            $affair = $import->handle($workspace, $user, $validated['short_number']);
        } catch (AffairAlreadyTrackedException $e) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('affairs.import.already_tracked')]);

            return $this->afterImport($workspace, $e->affair, $validated['reference'] ?? null);
        } catch (AffairNotFoundException) {
            throw ValidationException::withMessages(['short_number' => __('affairs.import.not_found', ['number' => $validated['short_number']])]);
        } catch (RuntimeException $e) {
            report($e);

            throw ValidationException::withMessages(['short_number' => __('affairs.import.unavailable')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.import.done')]);

        return $this->afterImport($workspace, $affair, $validated['reference'] ?? null);
    }

    /**
     * With a reference, go on with the result it was imported for.
     */
    private function afterImport(Workspace $workspace, Affair $affair, ?string $reference): RedirectResponse
    {
        return $reference !== null && $affair->isImported()
            ? to_route('workspaces.affairs.results.create', [$workspace, $affair, 'reference' => $reference])
            : to_route('workspaces.affairs.show', [$workspace, $affair]);
    }

    /**
     * An affair entered by hand (not, or not yet, in Curia Vista).
     */
    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        Gate::authorize('create', Affair::class);

        $validated = $this->validateAffair($request, $workspace, manual: true);

        /** @var User $user */
        $user = $request->user();

        $affair = DB::transaction(function () use ($validated, $workspace, $user) {
            $affair = new Affair(Arr::except($validated, ['topics', 'labels']));
            $affair->workspace_id = $workspace->id;
            $affair->created_by = $user->id;
            $affair->save();
            $affair->topics()->sync($validated['topics'] ?? []);
            $affair->labels()->sync($validated['labels'] ?? []);

            Audit::log('affair.created', $affair, ['title' => $affair->title], $user);

            return $affair;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.created')]);

        return to_route('workspaces.affairs.show', [$workspace, $affair]);
    }

    public function show(Request $request, Workspace $workspace, Affair $affair, AffairPage $page): Response
    {
        Gate::authorize('view', $affair);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('affairs/Show', $page->props($workspace, $affair, $user));
    }

    public function edit(Workspace $workspace, Affair $affair): Response
    {
        Gate::authorize('update', $affair);

        $affair->load(['labels', 'topics', 'businessType']);

        return Inertia::render('affairs/Edit', [
            'affair' => [
                ...AffairPresenter::listItem($affair),
                'businessTypeId' => $affair->business_type_id,
                'statusDate' => $affair->status_date?->toDateString(),
                'submissionDate' => $affair->submission_date?->toDateString(),
                'summary' => $affair->summary,
            ],
            'options' => $this->formOptions($workspace),
        ]);
    }

    public function update(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('update', $affair);

        // Imported affairs: the official fields come from the re-sync (D-042).
        $validated = $this->validateAffair($request, $workspace, manual: ! $affair->isImported());

        DB::transaction(function () use ($affair, $validated, $request) {
            $affair->fill($affair->isImported() ? ['summary' => $validated['summary'] ?? null] : Arr::except($validated, ['topics', 'labels']));
            $affair->save();

            if (! $affair->isImported()) {
                $affair->topics()->sync($validated['topics'] ?? []);
            }
            $affair->labels()->sync($validated['labels'] ?? []);
            $affair->touch();

            /** @var User $user */
            $user = $request->user();
            Audit::log('affair.updated', $affair, [], $user);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.saved')]);

        return to_route('workspaces.affairs.show', [$workspace, $affair]);
    }

    public function destroy(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('delete', $affair);

        $affair->delete();

        /** @var User $user */
        $user = $request->user();
        Audit::log('affair.deleted', $affair, ['title' => $affair->title, 'short_number' => $affair->short_number], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.deleted')]);

        return to_route('workspaces.affairs.index', $workspace);
    }

    /**
     * «Aus Curia Vista aktualisieren».
     */
    public function resync(Request $request, Workspace $workspace, Affair $affair, RefreshOfficialAffair $refresh): RedirectResponse
    {
        Gate::authorize('update', $affair);

        if (! $affair->isImported()) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('affairs.not_imported')]);

            return back();
        }

        $this->allowSlowSource();

        try {
            /** @var OfficialAffair $official */
            $official = $affair->officialAffair;
            $refresh->handle($official);
        } catch (RuntimeException $e) {
            report($e);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('affairs.import.unavailable')]);

            return back();
        }

        /** @var User $user */
        $user = $request->user();
        Audit::log('affair.resynced', $affair, [], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.resynced')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAffair(Request $request, Workspace $workspace, bool $manual): array
    {
        $labelRule = Rule::exists(Label::class, 'id')->where('workspace_id', $workspace->id);

        $rules = [
            'summary' => ['nullable', 'string', 'max:5000'],
            'labels' => ['array'],
            'labels.*' => ['uuid', $labelRule],
        ];

        if ($manual) {
            $rules += [
                'title' => ['required', 'string', 'max:500'],
                'business_type_id' => ['nullable', 'integer', Rule::exists(BusinessType::class, 'id')],
                'status' => ['nullable', 'string', 'max:255'],
                'status_date' => ['nullable', 'date'],
                'submission_date' => ['nullable', 'date'],
                'topics' => ['array'],
                'topics.*' => ['integer', Rule::exists(Topic::class, 'id')],
            ];
        }

        return $request->validate($rules);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Workspace $workspace): array
    {
        return [
            'topics' => Topic::query()->orderBy('name_de')->get()->map(AffairPresenter::topic(...)),
            'labels' => $workspace->labels->map(AffairPresenter::label(...)),
            'types' => $this->typeOptions(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function typeOptions(): array
    {
        /** @var array<int, string> $types */
        $types = BusinessType::query()->orderBy('name_de')->pluck('name_de', 'id')->all();

        return $types;
    }
}
