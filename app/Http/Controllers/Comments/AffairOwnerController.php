<?php

namespace App\Http\Controllers\Comments;

use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Parliament\Person;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * «Gotte/Götti»: who talks to which member about this affair (PLAN.md §7.1).
 */
class AffairOwnerController extends Controller
{
    public function update(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('update', $affair);

        $memberIds = $workspace->members()->pluck('users.id')->all();
        $validated = $request->validate([
            'person_id' => ['required', 'integer', Rule::exists(Person::class, 'id')],
            'user_ids' => ['array'],
            'user_ids.*' => ['integer', Rule::in($memberIds)],
        ]);

        DB::transaction(function () use ($workspace, $affair, $validated) {
            DB::table('affair_member_owners')->where('affair_id', $affair->id)->where('person_id', $validated['person_id'])->delete();

            $now = now();
            DB::table('affair_member_owners')->insert(array_map(fn (int $userId) => [
                'workspace_id' => $workspace->id,
                'affair_id' => $affair->id,
                'person_id' => $validated['person_id'],
                'user_id' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ], array_values(array_unique($validated['user_ids'] ?? []))));
        });

        return back();
    }
}
