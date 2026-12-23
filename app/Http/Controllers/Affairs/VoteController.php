<?php

namespace App\Http\Controllers\Affairs;

use App\Committees\CommitteeVisibility;
use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\OurPosition;
use App\Enums\VoteKind;
use App\Enums\VoteStatus;
use App\Enums\VoteType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AffairPresenter;
use App\Http\Presenters\PersonOptions;
use App\Models\Affair;
use App\Models\Parliament\Committee;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialBill;
use App\Models\Parliament\Person;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Parliament\Roster;
use App\Support\Audit;
use App\Support\RichText\InvalidRichTextException;
use App\Support\RichText\TiptapRenderer;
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
    /** The rest decides how the result reads, so it is fixed while there is one (D-076, D-082, D-101). */
    private const array EDITABLE_WITH_RESULT = ['title', 'description', 'text_json', 'text_html', 'author_person_id', 'submitted_on'];

    public function __construct(private readonly Roster $roster) {}

    public function create(Request $request, Workspace $workspace, Affair $affair): Response
    {
        Gate::authorize('create', Vote::class);

        /** @var User $user */
        $user = $request->user();

        return $this->form($workspace, $affair, null, $user);
    }

    public function store(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('create', Vote::class);

        /** @var User $user */
        $user = $request->user();

        $validated = $this->validated($request, $affair, $this->decidingCommittee($request, $workspace, $user));

        $vote = new Vote($validated);
        $vote->forceFill(self::text($validated));
        $vote->committee_id = $validated['committee_id'] ?? null;
        self::fitStatus($vote);
        $vote->workspace_id = $workspace->id;
        $vote->affair_id = $affair->id;
        $vote->created_by = $user->id;
        $vote->position = (int) $affair->votes()->max('position') + 1;
        $vote->save();
        $affair->touch();

        Audit::log('vote.created', $vote, ['affair_id' => $affair->id, 'committee_id' => $vote->committee_id, 'council' => $vote->council->value, 'type' => $vote->type->value], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.votes.created')]);

        return to_route('workspaces.affairs.show', [$workspace, $affair]);
    }

    public function edit(Request $request, Workspace $workspace, Affair $affair, Vote $vote): Response
    {
        Gate::authorize('update', $vote);

        /** @var User $user */
        $user = $request->user();

        return $this->form($workspace, $affair, $vote, $user);
    }

    public function update(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('update', $vote);

        // Who decides is fixed once the Entscheid exists (D-103).
        $validated = $this->validated($request, $affair, $vote->committee);

        DB::transaction(function () use ($vote, $validated) {
            // Wait for a result that is being linked right now.
            $current = Vote::query()->whereKey($vote->id)->lockForUpdate()->firstOrFail();
            $vote->setRawAttributes($current->getAttributes(), true)->fill($validated)->forceFill(self::text($validated));
            self::fitStatus($vote);
            $changed = array_diff(array_keys($vote->getDirty()), self::EDITABLE_WITH_RESULT);

            if ($vote->hasResult() && $changed !== []) {
                throw ValidationException::withMessages(array_fill_keys($changed, __('results.vote_fixed')));
            }

            $vote->save();
        });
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

        /** @var User $user */
        $user = $request->user();
        $vote->moveToTrash($user);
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

    private function form(Workspace $workspace, Affair $affair, ?Vote $vote, User $user): Response
    {
        $affair->loadMissing('officialAffair.bills');
        $today = CarbonImmutable::today();

        $authors = [];
        foreach (Council::cases() as $council) {
            $authors[$council->value] = PersonOptions::members($this->roster, $council, $today);
        }

        // An author who has left since stays selectable.
        if ($vote?->author !== null && ! collect($authors[$vote->council->value])->contains('value', (string) $vote->author->id)) {
            $authors[$vote->council->value][] = ['value' => (string) $vote->author->id, 'label' => trim($vote->author->last_name.' '.$vote->author->first_name), 'description' => ''];
        }

        foreach ($authors as $council => $options) {
            usort($options, fn (array $a, array $b) => strcoll($a['label'], $b['label']));
            $authors[$council] = $options;
        }

        return Inertia::render('votes/Form', [
            'affair' => ['id' => $affair->id, 'title' => $affair->title, 'shortNumber' => $affair->short_number],
            'vote' => $vote === null ? null : AffairPresenter::vote($vote),
            'options' => [
                'councils' => Council::options(),
                'types' => VoteType::options(),
                // Per type, in this order (D-101).
                'statuses' => collect(VoteType::cases())->mapWithKeys(fn (VoteType $type) => [
                    $type->value => collect($type->statuses())->mapWithKeys(fn (VoteStatus $s) => [$s->value => $s->label()])->all(),
                ])->all(),
                'authors' => $authors,
                'kinds' => VoteKind::options(),
                'positions' => OurPosition::options(),
                'majorityRules' => MajorityRule::options(),
                // Only Kommissionen of the user's Kreise, with Kommissionsarbeit on (D-103).
                'committees' => $vote === null ? self::committeeOptions($workspace, $user) : [],
                'bills' => ($affair->officialAffair->bills ?? collect())
                    ->map(fn (OfficialBill $bill) => ['id' => $bill->id, 'label' => trim("{$bill->number} {$bill->title_de}")])
                    ->values(),
            ],
        ]);
    }

    /**
     * Kommissionen the user may let decide: those of their Kreise that still
     * decide, if the workspace does Kommissionsarbeit and the user has access.
     *
     * @return list<array{value: string, label: string, description: string, council: string, circles: list<string>}>
     */
    private static function committeeOptions(Workspace $workspace, User $user): array
    {
        $ids = CommitteeVisibility::committeeIdsFor($user, $workspace);

        if ($ids === []) {
            return [];
        }

        // All Kreise of the workspace that include it see the Entscheid.
        $circles = DB::table('circle_committee')
            ->join('circles', 'circles.id', '=', 'circle_committee.circle_id')
            ->where('circles.workspace_id', $workspace->id)
            ->whereIn('circle_committee.committee_id', $ids)
            ->orderBy('circles.name')
            ->get(['circle_committee.committee_id', 'circles.name'])
            ->groupBy('committee_id');

        return array_values(Committee::query()->deciding()->whereIn('id', $ids)
            ->orderBy('council')->orderBy('abbreviation')
            ->get(['id', 'abbreviation', 'name_de', 'council'])
            ->map(fn (Committee $c) => [
                'value' => (string) $c->id,
                'label' => $c->abbreviation ?? $c->name_de,
                'description' => $c->name_de,
                'council' => $c->council->value,
                'circles' => array_values(array_map('strval', $circles->get($c->id, collect())->pluck('name')->all())),
            ])
            ->all());
    }

    /**
     * The Kommission chosen for a new Entscheid, or null for the council.
     */
    private function decidingCommittee(Request $request, Workspace $workspace, User $user): ?Committee
    {
        $data = $request->validate([
            'decider' => ['sometimes', Rule::in(['council', 'committee'])],
            'committee_id' => ['nullable', 'required_if:decider,committee', 'integer'],
        ]);

        if (($data['decider'] ?? 'council') !== 'committee') {
            return null;
        }

        $allowed = array_column(self::committeeOptions($workspace, $user), 'value');
        if (! in_array((string) $data['committee_id'], $allowed, true)) {
            throw ValidationException::withMessages(['committee_id' => __('affairs.votes.errors.committee_not_allowed')]);
        }

        return Committee::query()->whereKey($data['committee_id'])->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Affair $affair, ?Committee $committee = null): array
    {
        // The council of a Kommission is that of the Kommission (D-103).
        if ($committee !== null && $committee->council !== null) {
            $request->merge(['council' => $committee->council->value]);
        }

        $type = VoteType::tryFrom((string) $request->input('type')) ?? VoteType::Abstimmung;
        $antrag = $type === VoteType::Antrag;

        $validated = $request->validate([
            'council' => ['required', Rule::enum(Council::class)],
            // Optional for older clients: an Abstimmung, status unchanged or «Geplant».
            'type' => ['sometimes', 'required', Rule::enum(VoteType::class)],
            'status' => ['sometimes', 'required', Rule::enum(VoteStatus::class)->only($type->statuses())],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'kind' => ['required', Rule::enum(VoteKind::class)],
            'official_bill_id' => ['nullable', 'integer', Rule::exists(OfficialBill::class, 'id')->where('official_affair_id', $affair->official_affair_id ?? 0)],
            'planned_date' => ['nullable', 'date'],
            'roster_date' => ['nullable', 'date'],
            'our_position' => ['required', Rule::enum(OurPosition::class)],
            'majority_rule' => ['required', Rule::enum(MajorityRule::class)],
            // Antrag only (D-101); ignored for an Abstimmung.
            'author_person_id' => ['nullable', 'integer', Rule::exists(Person::class, 'id')],
            'submitted_on' => ['nullable', 'date'],
            'text' => ['nullable', 'array'],
        ], [
            'status.enum' => __('affairs.votes.errors.status_for_type'),
        ]);

        $validated['roster_date'] ??= Vote::defaultRosterDate($validated['planned_date'] ?? null);

        if ($committee !== null) {
            $validated['committee_id'] = $committee->id;
            // The majority of all members exists only in the councils (Art. 159 Abs. 3 BV).
            $validated['majority_rule'] = MajorityRule::Simple->value;

            if (in_array(VoteKind::from($validated['kind']), Vote::COUNCIL_ONLY_KINDS, true)) {
                throw ValidationException::withMessages(['kind' => __('affairs.votes.errors.kind_council_only')]);
            }
        }

        if (! $antrag) {
            $validated['author_person_id'] = null;
            $validated['submitted_on'] = null;
            $validated['text'] = null;
        }

        // The author sat in that council on the roster day.
        if (($validated['author_person_id'] ?? null) !== null) {
            $council = Council::from($validated['council']);
            $member = CouncilMembership::query()->where('person_id', $validated['author_person_id'])
                ->where('council', $council)->activeOn($validated['roster_date'])->exists();

            if (! $member) {
                throw ValidationException::withMessages(['author_person_id' => __('affairs.votes.errors.author_not_member', ['council' => $council->label()])]);
            }
        }

        return $validated;
    }

    /**
     * A status the type does not have (only possible when none was sent)
     * falls back to «Geplant».
     */
    private static function fitStatus(Vote $vote): void
    {
        if (! in_array($vote->status, $vote->type->statuses(), true)) {
            $vote->status = VoteStatus::Geplant;
        }
    }

    /**
     * The Antrag text, checked and rendered on the server (D-055). An empty
     * editor means no text.
     *
     * @param  array<string, mixed>  $validated
     * @return array{text_json?: array<string, mixed>|null, text_html?: string|null}
     */
    private static function text(array $validated): array
    {
        // Not sent: leave the text as it is.
        if (! array_key_exists('text', $validated)) {
            return [];
        }

        $text = $validated['text'];

        if ($text === null) {
            return ['text_json' => null, 'text_html' => null];
        }

        try {
            $rendered = (new TiptapRenderer)->render($text);
        } catch (InvalidRichTextException $e) {
            if (str_contains($e->getMessage(), 'empty')) {
                return ['text_json' => null, 'text_html' => null];
            }

            throw ValidationException::withMessages(['text' => __('affairs.votes.errors.text_invalid')]);
        }

        return ['text_json' => $text, 'text_html' => $rendered['html']];
    }
}
