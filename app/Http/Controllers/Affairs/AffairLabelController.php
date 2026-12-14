<?php

namespace App\Http\Controllers\Affairs;

use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Label;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Quick label assignment from the affair page and the list (label picker).
 * Optionally creates a new label in the same request.
 */
class AffairLabelController extends Controller
{
    public function update(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('update', $affair);

        $validated = $request->validate([
            'labels' => ['present', 'array'],
            'labels.*' => ['uuid', Rule::exists(Label::class, 'id')->where('workspace_id', $workspace->id)],
            'create' => ['nullable', 'string', 'max:60'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $ids = array_values(array_unique($validated['labels']));
        $name = trim((string) ($validated['create'] ?? ''));

        DB::transaction(function () use ($workspace, $affair, $user, &$ids, $name) {
            if ($name !== '') {
                Gate::authorize('create', Label::class);

                // Reuse an existing label of the same name (case-insensitive) instead of failing.
                $label = Label::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

                if ($label === null) {
                    $label = new Label(['name' => $name, 'color' => Label::colorFor($name)]);
                    $label->workspace_id = $workspace->id;
                    $label->save();
                    Audit::log('label.created', $label, ['name' => $label->name], $user);
                }

                $ids[] = $label->id;
            }

            $changes = $affair->labels()->sync(array_values(array_unique($ids)));

            if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                Audit::log('affair.labels_changed', $affair, [
                    'attached' => $changes['attached'],
                    'detached' => $changes['detached'],
                ], $user);
            }
        });

        return back();
    }
}
