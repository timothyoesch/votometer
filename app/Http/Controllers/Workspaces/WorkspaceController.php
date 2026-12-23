<?php

namespace App\Http\Controllers\Workspaces;

use App\Actions\Workspaces\CreateWorkspace;
use App\Agreements\Acceptances;
use App\Agreements\Agreement;
use App\Enums\VoteStatus;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AffairPresenter;
use App\Models\Affair;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $workspaces = $user->workspaces()->active()
            ->withCount('members')
            ->orderBy('name')
            ->get()
            ->map(fn (Workspace $workspace) => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'role' => $workspace->membership->role->value,
                'roleLabel' => $workspace->membership->role->label(),
                'membersCount' => $workspace->members_count,
            ]);

        return Inertia::render('workspaces/Index', [
            'workspaces' => $workspaces,
            'canCreate' => $user->can('create', Workspace::class),
        ]);
    }

    public function store(Request $request, CreateWorkspace $create): RedirectResponse
    {
        Gate::authorize('create', Workspace::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $workspace = $create->handle($user, $validated['name']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.created')]);

        return to_route('workspaces.show', $workspace);
    }

    public function show(Request $request, Workspace $workspace): Response
    {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();
        $role = $user->roleIn($workspace) ?? WorkspaceRole::Viewer;

        // Never Kommissions-Entscheide on the dashboard (rule 2, D-103).
        $upcoming = Vote::query()->outsideCommittees()
            ->with(['affair:id,title,short_number', 'result.officialVote', 'author'])
            ->whereIn('status', VoteStatus::openValues())
            ->whereDate('planned_date', '>=', CarbonImmutable::today())
            ->orderBy('planned_date')
            ->limit(10)
            ->get()
            ->map(fn (Vote $vote) => [
                ...AffairPresenter::vote($vote),
                'affairId' => $vote->affair_id,
                'affairTitle' => $vote->affair->title,
                'affairShortNumber' => $vote->affair->short_number,
            ]);

        $recent = Affair::query()
            ->with(['businessType', 'labels', 'topics'])
            ->latest('updated_at')
            ->limit(5)
            ->get()
            ->map(fn (Affair $affair) => AffairPresenter::listItem($affair));

        // A Kreis member who still lacks what Kommission content needs (D-102).
        $inCircle = $workspace->committee_work && $workspace->circles()->whereHas('members', fn ($q) => $q->whereKey($user->id))->exists();
        $committeeAccess = $inCircle && ! $user->hasCommitteeAccess() ? [
            'agreement' => Acceptances::hasAccepted($user, Agreement::Committee),
            'twoFactor' => $user->hasConfirmedTwoFactor(),
        ] : null;

        return Inertia::render('workspaces/Show', [
            'committeeAccess' => $committeeAccess,
            'workspace' => [
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'membersCount' => $workspace->members()->count(),
                'roleLabel' => $role->label(),
            ],
            'upcomingVotes' => $upcoming,
            'recentAffairs' => $recent,
            'affairsCount' => Affair::query()->count(),
            'can' => ['createAffairs' => Gate::allows('create', Affair::class)],
        ]);
    }

    public function edit(Workspace $workspace): Response
    {
        Gate::authorize('update', $workspace);

        return Inertia::render('workspaces/Settings', [
            'workspace' => [
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'committeeWork' => $workspace->committee_work,
            ],
        ]);
    }

    public function update(Request $request, Workspace $workspace): RedirectResponse
    {
        Gate::authorize('update', $workspace);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'committee_work' => ['sometimes', 'boolean'],
        ]);

        $old = $workspace->name;
        $workspace->update([
            'name' => trim($validated['name']),
            'committee_work' => $validated['committee_work'] ?? $workspace->committee_work,
        ]);

        if ($old !== $workspace->name) {
            Audit::log('workspace.renamed', $workspace, ['old' => $old, 'new' => $workspace->name]);
        }

        // Switching it off hides the Kreise but keeps them (D-102).
        if ($workspace->wasChanged('committee_work')) {
            Audit::log($workspace->committee_work ? 'workspace.committee_work_enabled' : 'workspace.committee_work_disabled', $workspace);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.saved')]);

        return to_route('workspaces.edit', $workspace);
    }
}
