<?php

namespace App\Http\Controllers\Tasks;

use App\Enums\Stance;
use App\Enums\VoteStatus;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Parliament\Person;
use App\Models\Task;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Support\LastContacts;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Meine Gespräche» (D-108): the members I am Pat*in of, across all
 * Geschäfte, most urgent first. Never Kommission content (rule 2, D-103).
 */
class ConversationController extends Controller
{
    /** Not firm: worth a conversation. */
    public const array NOT_FIRM = [Stance::Unknown, Stance::LeanYes, Stance::LeanNo];

    public function __invoke(Request $request, Workspace $workspace): Response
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
            ->get(['affair_member_owners.person_id', 'affair_member_owners.affair_id']);
        $personIds = $owned->pluck('person_id')->unique()->map(fn ($id) => (int) $id)->values()->all();

        $people = Person::query()->whereIn('id', $personIds)
            ->with(['currentCouncilMembership.canton', 'currentParlGroupMembership.parlGroup'])
            ->get()->keyBy('id');

        // Open Entscheide of those Geschäfte, outside every Kommission.
        $votes = Vote::query()->outsideCommittees()
            ->whereIn('affair_id', $owned->pluck('affair_id')->unique())
            ->whereNull('result_id')
            ->whereIn('status', VoteStatus::openValues())
            ->with(['affair:id,title,short_number', 'mainScenario:id,vote_id'])
            ->get();
        $stances = Assessment::query()
            ->whereIn('scenario_id', $votes->pluck('mainScenario.id')->filter())
            ->whereIn('person_id', $personIds)
            ->where('off_roster', false)
            ->get(['scenario_id', 'person_id', 'stance'])
            ->groupBy('person_id')->map(fn (Collection $rows) => $rows->pluck('stance', 'scenario_id'));

        $contacts = LastContacts::for($workspace->id, array_values($personIds));
        $tasks = Task::query()->outsideCommittees()->outsideTrash()->whereNull('done_at')->whereIn('person_id', $personIds)
            ->selectRaw('person_id, count(*) as open')->groupBy('person_id')->pluck('open', 'person_id');
        $affairsOf = $owned->groupBy('person_id')->map(fn (Collection $rows) => $rows->pluck('affair_id')->all());

        $rows = collect($personIds)->filter(fn (int $id) => $people->has($id))->map(function (int $id) use ($people, $votes, $stances, $contacts, $tasks, $affairsOf, $today, $workspace) {
            $person = $people[$id];
            $council = $person->currentCouncilMembership?->council;
            $entscheide = $votes
                ->filter(fn (Vote $v) => in_array($v->affair_id, $affairsOf[$id] ?? [], true) && ($council === null || $v->council === $council))
                ->map(function (Vote $v) use ($stances, $id) {
                    /** @var Stance $stance */
                    $stance = ($v->mainScenario === null ? null : ($stances[$id][$v->mainScenario->id] ?? null)) ?? Stance::Unknown;

                    return [
                        'id' => $v->id,
                        'title' => $v->title,
                        'council' => $v->council->value,
                        'plannedDate' => $v->planned_date?->toDateString(),
                        'affair' => ['id' => $v->affair->id, 'title' => $v->affair->title, 'shortNumber' => $v->affair->short_number],
                        'stance' => $stance->value,
                        'firm' => ! in_array($stance, self::NOT_FIRM, true),
                    ];
                })
                ->sortBy(fn (array $e) => $e['plannedDate'] ?? '9999-12-31')
                ->values();

            $upcoming = $entscheide->filter(fn (array $e) => $e['plannedDate'] !== null && $e['plannedDate'] >= $today->toDateString());
            $group = $person->currentParlGroupMembership?->parlGroup;

            return [
                'id' => $id,
                'name' => $person->full_name,
                'lastName' => $person->last_name,
                'portrait' => $person->portrait_path === null ? null : route('portraits.show', $person),
                'canton' => $person->currentCouncilMembership?->canton?->abbreviation,
                'council' => $council?->value,
                'parlGroup' => $group === null ? null : ['abbreviation' => $group->abbreviation, 'color' => $group->color],
                'entscheide' => $entscheide->all(),
                'lastContact' => ($contacts[$id] ?? null)?->toDateString(),
                'nextDate' => $upcoming->first()['plannedDate'] ?? null,
                // The next date with a Haltung that isn't firm: what makes it urgent.
                'urgentDate' => $upcoming->first(fn (array $e) => ! $e['firm'])['plannedDate'] ?? null,
                'openTasks' => (int) ($tasks[$id] ?? 0),
                'personUrl' => route('workspaces.people.show', [$workspace->slug, $id]),
            ];
        })
            ->sortBy([
                fn (array $a, array $b) => ($a['urgentDate'] ?? '9999-12-31') <=> ($b['urgentDate'] ?? '9999-12-31'),
                fn (array $a, array $b) => ($a['nextDate'] ?? '9999-12-31') <=> ($b['nextDate'] ?? '9999-12-31'),
                fn (array $a, array $b) => strcoll($a['lastName'], $b['lastName']),
            ])
            ->values();

        return Inertia::render('conversations/Index', ['people' => $rows, 'stances' => Stance::options()]);
    }
}
