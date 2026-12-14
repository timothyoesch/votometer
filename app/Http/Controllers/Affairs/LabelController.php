<?php

namespace App\Http\Controllers\Affairs;

use App\Http\Controllers\Controller;
use App\Http\Presenters\AffairPresenter;
use App\Models\Label;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The workspace's own labels (e.g. «Tierschutz»).
 */
class LabelController extends Controller
{
    public function index(Workspace $workspace): Response
    {
        Gate::authorize('viewAny', Label::class);

        return Inertia::render('labels/Index', [
            'labels' => $workspace->labels()->withCount('affairs')->get()->map(fn (Label $label) => [
                ...AffairPresenter::label($label),
                'affairsCount' => $label->getAttribute('affairs_count'),
            ]),
            'palette' => Label::PALETTE,
            'can' => ['manage' => Gate::allows('create', Label::class)],
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        Gate::authorize('create', Label::class);

        $label = new Label($this->validated($request, $workspace));
        $label->workspace_id = $workspace->id;
        $label->save();

        $this->audit($request, 'label.created', $label);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.labels.created')]);

        return back();
    }

    public function update(Request $request, Workspace $workspace, Label $label): RedirectResponse
    {
        Gate::authorize('update', $label);

        $label->update($this->validated($request, $workspace, $label));

        $this->audit($request, 'label.updated', $label);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.labels.saved')]);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Label $label): RedirectResponse
    {
        Gate::authorize('delete', $label);

        $label->delete();

        $this->audit($request, 'label.deleted', $label);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.labels.deleted')]);

        return back();
    }

    /**
     * @return array{name: string, color: string}
     */
    private function validated(Request $request, Workspace $workspace, ?Label $label = null): array
    {
        /** @var array{name: string, color: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60',
                Rule::unique(Label::class)->where('workspace_id', $workspace->id)->ignore($label?->id)],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $validated['name'] = trim($validated['name']);
        $validated['color'] = strtoupper($validated['color']);

        return $validated;
    }

    private function audit(Request $request, string $event, Label $label): void
    {
        /** @var User $user */
        $user = $request->user();
        Audit::log($event, $label, ['name' => $label->name], $user);
    }
}
