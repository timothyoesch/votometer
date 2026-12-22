<?php

namespace App\Http\Controllers\Circles;

use App\Agreements\Acceptances;
use App\Agreements\Agreement;
use App\Http\Controllers\Controller;
use App\Models\AgreementAcceptance;
use App\Models\Circle;
use App\Models\Parliament\Committee;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\OwnerJoinedCircle;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kreise for Kommissionsarbeit (D-102). Owners manage them; members see the
 * Kreise they belong to. Only when the workspace has «Kommissionsarbeit» on.
 */
class CircleController extends Controller
{
    public function index(Request $request, Workspace $workspace): Response
    {
        self::ensureEnabled($workspace);

        /** @var User $user */
        $user = $request->user();
        $manage = $user->can('update', $workspace);

        $circles = $workspace->circles()
            ->with(['members' => fn ($q) => $q->orderBy('name'), 'committees'])
            ->when(! $manage, fn ($q) => $q->whereHas('members', fn ($m) => $m->whereKey($user->id)))
            ->get();

        $deciding = Committee::query()->deciding()->pluck('id')->flip();

        $accepted = AgreementAcceptance::query()
            ->where('agreement', Agreement::Committee)
            ->where('version', Agreement::Committee->version())
            ->whereIn('user_id', $circles->flatMap->members->pluck('id')->unique())
            ->pluck('user_id')
            ->flip();

        return Inertia::render('circles/Index', [
            'workspace' => ['name' => $workspace->name, 'slug' => $workspace->slug],
            'circles' => $circles->map(fn (Circle $circle) => [
                'id' => $circle->id,
                'name' => $circle->name,
                'committees' => $circle->committees
                    ->sortBy([['council', 'asc'], ['abbreviation', 'asc']])
                    ->map(fn (Committee $c) => [
                        'id' => $c->id,
                        'abbreviation' => $c->abbreviation ?? $c->name_de,
                        'name' => $c->name_de,
                        'active' => $deciding->has($c->id),
                    ])
                    ->values(),
                'members' => $circle->members->map(fn (User $member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'isSelf' => $member->is($user),
                    'agreement' => $accepted->has($member->id),
                    'twoFactor' => $member->hasConfirmedTwoFactor(),
                ])->values(),
            ])->values(),
            'own' => [
                'inCircle' => $circles->contains(fn (Circle $c) => $c->members->contains($user)),
                'agreement' => Acceptances::hasAccepted($user, Agreement::Committee),
                'twoFactor' => $user->hasConfirmedTwoFactor(),
            ],
            'options' => $manage ? [
                'committees' => self::committeeOptions(),
                'members' => $workspace->members()->orderBy('name')->get()
                    ->map(fn (User $m) => ['value' => (string) $m->id, 'label' => $m->name, 'description' => $m->email])
                    ->values(),
            ] : null,
            'can' => ['manage' => $manage],
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        self::ensureEnabled($workspace);
        Gate::authorize('update', $workspace);

        $validated = $this->validated($request, $workspace);
        $circle = new Circle(['name' => $validated['name'], 'created_by' => $request->user()?->id]);
        $circle->workspace_id = $workspace->id;
        $circle->save();
        $circle->committees()->sync($validated['committees']);

        Audit::log('circle.created', $circle, ['committee_ids' => $validated['committees']]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('circles.created')]);

        return to_route('workspaces.circles.index', $workspace);
    }

    public function update(Request $request, Workspace $workspace, Circle $circle): RedirectResponse
    {
        self::ensureEnabled($workspace);
        Gate::authorize('update', $workspace);

        $validated = $this->validated($request, $workspace, $circle);

        if ($circle->name !== $validated['name']) {
            $circle->update(['name' => $validated['name']]);
            Audit::log('circle.renamed', $circle);
        }

        $changes = $circle->committees()->sync($validated['committees']);
        if ($changes['attached'] !== [] || $changes['detached'] !== []) {
            Audit::log('circle.committees_changed', $circle, ['attached' => $changes['attached'], 'detached' => $changes['detached']]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('circles.saved')]);

        return to_route('workspaces.circles.index', $workspace);
    }

    public function destroy(Workspace $workspace, Circle $circle): RedirectResponse
    {
        self::ensureEnabled($workspace);
        Gate::authorize('update', $workspace);

        Audit::log('circle.deleted', $circle, ['member_ids' => $circle->members()->pluck('users.id')->all()]);
        $circle->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('circles.deleted')]);

        return to_route('workspaces.circles.index', $workspace);
    }

    public function addMember(Request $request, Workspace $workspace, Circle $circle): RedirectResponse
    {
        self::ensureEnabled($workspace);
        Gate::authorize('update', $workspace);

        $validated = $request->validate(['user_id' => ['required', 'integer']]);
        /** @var User|null $member */
        $member = $workspace->members()->whereKey($validated['user_id'])->first();

        if ($member === null) {
            throw ValidationException::withMessages(['user_id' => __('circles.errors.not_member')]);
        }

        if ($circle->members()->whereKey($member->id)->exists()) {
            return to_route('workspaces.circles.index', $workspace);
        }

        /** @var User $actor */
        $actor = $request->user();
        $others = $circle->members()->get();
        $circle->members()->attach($member->id, ['added_by' => $actor->id, 'created_at' => now()]);
        Audit::log('circle.member_added', $circle, ['user_id' => $member->id]);

        // An owner who adds themselves is not exempt from the rules, and the
        // others in the Kreis learn of it (D-102).
        if ($member->is($actor) && $others->isNotEmpty()) {
            Notification::send($others, new OwnerJoinedCircle(route('workspaces.circles.index', $workspace)));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('circles.member_added')]);

        return to_route('workspaces.circles.index', $workspace);
    }

    public function removeMember(Workspace $workspace, Circle $circle, User $member): RedirectResponse
    {
        self::ensureEnabled($workspace);
        Gate::authorize('update', $workspace);

        $circle->members()->detach($member->id);
        Audit::log('circle.member_removed', $circle, ['user_id' => $member->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('circles.member_removed')]);

        return to_route('workspaces.circles.index', $workspace);
    }

    /**
     * By council; a Subkommission names its main committee (`parentId`), if
     * that is offered too.
     *
     * @return list<array{id: int, abbreviation: string, name: string, council: string, parentId: int|null}>
     */
    public static function committeeOptions(): array
    {
        $committees = Committee::query()->deciding()
            ->orderBy('council')->orderBy('abbreviation')
            ->get(['id', 'parl_number', 'abbreviation', 'name_de', 'council', 'main_committee_number']);
        $ids = $committees->pluck('id', 'parl_number');

        return array_values($committees
            ->map(fn (Committee $c) => [
                'id' => $c->id,
                'abbreviation' => $c->abbreviation ?? $c->name_de,
                'name' => $c->name_de,
                'council' => $c->council->value,
                'parentId' => $c->main_committee_number !== null ? $ids->get($c->main_committee_number) : null,
            ])
            ->all());
    }

    /**
     * @return array{name: string, committees: list<int>}
     */
    private function validated(Request $request, Workspace $workspace, ?Circle $circle = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100',
                Rule::unique('circles', 'name')->where('workspace_id', $workspace->id)->ignore($circle?->id)],
            'committees' => ['required', 'array', 'min:1'],
            // Kommissionen that no longer decide (a disbanded Subkommission)
            // may stay, so the Kreis keeps their past Entscheide (D-102).
            'committees.*' => ['integer', Rule::in([
                ...array_column(self::committeeOptions(), 'id'),
                ...($circle?->committees()->pluck('committees.id')->all() ?? []),
            ])],
        ], [
            'committees.required' => __('circles.errors.no_committee'),
            'committees.min' => __('circles.errors.no_committee'),
        ]);

        return [
            'name' => trim($validated['name']),
            'committees' => array_values(array_unique(array_map(intval(...), $validated['committees']))),
        ];
    }

    private static function ensureEnabled(Workspace $workspace): void
    {
        abort_unless($workspace->committee_work, 404);
    }
}
