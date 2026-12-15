<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AssessmentEvent;
use App\Models\Scenario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

trait ShowsMemberHistory
{
    /**
     * History of one member in this scenario (PLAN.md §6.4).
     */
    protected function memberHistory(Request $request, Scenario $scenario): JsonResponse
    {
        Gate::authorize('view', $scenario);

        $personId = (int) $request->validate(['person' => ['required', 'integer']])['person'];

        $events = AssessmentEvent::query()
            ->where('scenario_id', $scenario->id)
            ->where('person_id', $personId)
            ->with('actor')
            ->latest('created_at')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (AssessmentEvent $e) => [
                'id' => $e->id,
                'at' => $e->created_at->toIso8601String(),
                'by' => $e->actor?->actorName(),
                'old' => $e->old_stance,
                'new' => $e->new_stance,
                'confidence' => $e->new_confidence,
                'source' => $e->new_source,
                'note' => $e->new_note !== $e->old_note ? $e->new_note : null,
                'undo' => $e->undo_of_batch_id !== null,
            ]);

        return response()->json(['events' => $events]);
    }
}
