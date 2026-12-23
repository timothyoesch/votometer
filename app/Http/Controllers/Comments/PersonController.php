<?php

namespace App\Http\Controllers\Comments;

use App\Comments\CommentFeed;
use App\Comments\CommentService;
use App\Enums\Council;
use App\Http\Controllers\Affairs\AffairController;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AffairPresenter;
use App\Http\Presenters\CommentPresenter;
use App\Http\Presenters\TaskPresenter;
use App\Models\Affair;
use App\Models\AssessmentEvent;
use App\Models\Comment;
use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\Person;
use App\Models\Scenario;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Parliament\InterestPresenter;
use App\Parliament\Roster;
use App\Tally\PersonHints;
use App\Tally\ResultComparison;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The person page: profile, and everything the current workspace knows
 * about the member – never data from other workspaces (PLAN.md §4.2).
 */
class PersonController extends Controller
{
    /**
     * All current members of both councils, with what the workspace knows
     * about them (owner, number of comments).
     */
    public function index(Request $request, Workspace $workspace, Roster $roster): Response
    {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();
        $today = CarbonImmutable::today();

        $owned = DB::table('affair_member_owners')
            ->join('affairs', 'affairs.id', '=', 'affair_member_owners.affair_id')
            ->whereNull('affairs.deleted_at')
            ->where('affair_member_owners.workspace_id', $workspace->id)
            ->where('affair_member_owners.user_id', $user->id)
            ->distinct()
            ->pluck('affair_member_owners.person_id')
            ->flip();

        // Never Kommission content on the people pages (rule 2, D-103).
        $commentCounts = Comment::query()->outsideCommittees()->outsideTrash()
            ->where('workspace_id', $workspace->id)
            ->where('commentable_type', 'person')
            ->selectRaw('commentable_id, count(*) as total')
            ->groupBy('commentable_id')
            ->pluck('total', 'commentable_id');

        $members = collect(Council::cases())->flatMap(fn (Council $council) => $roster->members($council, $today))
            ->map(function ($membership) use ($owned, $commentCounts) {
                $person = $membership->person;
                $group = $person->parlGroupMemberships->first()?->parlGroup;

                return [
                    'id' => $person->id,
                    'name' => $person->full_name,
                    'lastName' => $person->last_name,
                    'firstName' => $person->first_name,
                    'council' => $membership->council->value,
                    'canton' => $membership->canton?->abbreviation,
                    'parlGroup' => $group === null ? null : ['id' => $group->id, 'abbreviation' => $group->abbreviation, 'color' => $group->color],
                    'party' => $person->partyMemberships->first()?->party->abbreviation,
                    'portrait' => $person->portrait_path === null ? null : route('portraits.show', $person),
                    'mine' => $owned->has($person->id),
                    'comments' => (int) ($commentCounts[(string) $person->id] ?? 0),
                ];
            })
            ->sortBy(fn ($m) => $m['lastName'].' '.$m['firstName'], SORT_LOCALE_STRING)
            ->values();

        return Inertia::render('people/Index', ['members' => $members]);
    }

    public function show(Request $request, Workspace $workspace, Person $person, PersonHints $hints): Response
    {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();
        $today = CarbonImmutable::today();
        $person->load(['currentCouncilMembership.canton', 'currentParlGroupMembership.parlGroup', 'currentPartyMembership.party', 'committeeMemberships.committee']);

        $assessments = $hints->for($person, $workspace->id);
        $comments = CommentFeed::forPerson($person, $workspace->id)->get();

        $events = AssessmentEvent::query()->outsideCommittees()
            ->where('workspace_id', $workspace->id)
            ->where('person_id', $person->id)
            ->with(['actor'])
            ->latest('created_at')
            ->limit(200)
            ->get();
        $scenarios = Scenario::withTrashed()
            ->with('vote:id,affair_id,title,council', 'vote.affair:id,title,short_number')
            ->whereIn('id', $events->pluck('scenario_id')->unique())
            ->get()->keyBy('id');

        return Inertia::render('people/Show', [
            'person' => [
                'id' => $person->id,
                'name' => $person->full_name,
                'portrait' => $person->portrait_path === null ? null : route('portraits.show', $person),
                'portraitSource' => $person->portrait_source_url,
                'council' => $person->currentCouncilMembership?->council->label(),
                'canton' => $person->currentCouncilMembership?->canton?->name_de,
                'parlGroup' => $person->currentParlGroupMembership?->parlGroup->name_de,
                'party' => $person->currentPartyMembership?->party->name_de,
                'committees' => $person->committeeMemberships
                    ->filter(fn (CommitteeMembership $m) => $m->isActiveOn($today))
                    ->map(fn (CommitteeMembership $m) => trim(($m->committee->abbreviation ?? $m->committee->name_de).($m->function_code === CommitteeMembership::FUNCTION_PRESIDENT ? ' ('.$m->function.')' : '')))
                    ->unique()->values(),
            ],
            'comments' => CommentPresenter::threads($comments, $user, $user->roleIn($workspace)),
            'events' => $events->map(function (AssessmentEvent $e) use ($scenarios) {
                $scenario = $scenarios[$e->scenario_id] ?? null;

                return [
                    'id' => $e->id,
                    'at' => $e->created_at->toIso8601String(),
                    'by' => $e->actor?->actorName(),
                    'old' => $e->old_stance,
                    'new' => $e->new_stance,
                    'undo' => $e->undo_of_batch_id !== null,
                    'scenario' => $scenario?->name,
                    'isMain' => (bool) $scenario?->is_main,
                    'vote' => $scenario === null ? null : ['id' => $scenario->vote->id, 'title' => $scenario->vote->title, 'council' => $scenario->vote->council->value],
                    'affair' => $scenario === null ? null : ['id' => $scenario->vote->affair->id, 'title' => $scenario->vote->affair->title, 'shortNumber' => $scenario->vote->affair->short_number],
                ];
            }),
            'assessments' => $assessments,
            // Official results without an Entscheid: how they voted, not rated (D-105).
            'unlinkedResults' => $hints->unlinkedResults($person, $workspace->id),
            // Register of interests and Lobbywatch (D-100).
            'interests' => InterestPresenter::full($person),
            // How often the main scenarios were right about this member.
            'accuracy' => ResultComparison::summary(array_filter(array_column($assessments, 'match'))),
            'owners' => DB::table('affair_member_owners')
                ->join('users', 'users.id', '=', 'affair_member_owners.user_id')
                ->join('affairs', 'affairs.id', '=', 'affair_member_owners.affair_id')
                ->where('affair_member_owners.workspace_id', $workspace->id)
                ->where('affair_member_owners.person_id', $person->id)
                ->whereNull('affairs.deleted_at')
                ->get(['affairs.id as affair_id', 'affairs.title', 'affairs.short_number', 'users.name'])
                ->map(fn ($row) => ['affairId' => $row->affair_id, 'affair' => $row->short_number ?? $row->title, 'name' => $row->name]),
            // For filing a comment under an affair; without: a general note (D-058).
            // The most recent ones; the select searches the rest on the server (D-091).
            'affairs' => Affair::query()->latest('updated_at')->orderBy('title')->limit(AffairController::OPTIONS)
                ->get(['id', 'title', 'short_number'])->map(AffairPresenter::option(...)),
            'mentionable' => self::mentionable($workspace),
            'canComment' => Gate::allows('create', Comment::class),
            // Tasks about this member, never Kommission content (rule 2, D-108).
            'tasks' => TaskPresenter::list(Task::query()->outsideCommittees()->outsideTrash()->where('person_id', $person->id), $user),
            'canCreateTasks' => Gate::allows('create', Task::class),
        ]);
    }

    /**
     * Hints for the vote page's member dialog: other affairs with a shared
     * label or topic.
     */
    public function hints(Request $request, Workspace $workspace, Affair $affair, PersonHints $hints): JsonResponse
    {
        Gate::authorize('view', $affair);

        $person = Person::query()->findOrFail((int) $request->validate(['person' => ['required', 'integer']])['person']);

        return response()->json(['hints' => $hints->for($person, $workspace->id, $affair)]);
    }

    /**
     * Interessenbindungen for the vote page's member dialog, shortened (D-100).
     */
    public function interests(Request $request, Workspace $workspace, Affair $affair): JsonResponse
    {
        Gate::authorize('view', $affair);

        return response()->json(self::interestSummary($request));
    }

    /**
     * Shared with the guest view: parliament data, the same for everyone.
     *
     * @return array<string, mixed>
     */
    public static function interestSummary(Request $request): array
    {
        $person = Person::query()->findOrFail((int) $request->validate(['person' => ['required', 'integer']])['person']);

        return InterestPresenter::summary($person);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function mentionable(Workspace $workspace): array
    {
        $result = [];
        foreach (CommentService::mentionable($workspace) as $id => $name) {
            $result[] = ['id' => $id, 'name' => $name];
        }

        return $result;
    }
}
