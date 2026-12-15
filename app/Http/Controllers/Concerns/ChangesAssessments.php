<?php

namespace App\Http\Controllers\Concerns;

use App\Contracts\Actor;
use App\Enums\AssessmentSource;
use App\Enums\Confidence;
use App\Enums\Stance;
use App\Models\Scenario;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioLockedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Change assessments (one click or a mass change, always one batch) and undo
 * a batch, for members and for guests.
 */
trait ChangesAssessments
{
    private const MAX_CHANGES = 250;

    protected function applyChanges(Request $request, Scenario $scenario, Actor $actor): JsonResponse
    {
        Gate::authorize('assess', $scenario);

        $validated = $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:'.self::MAX_CHANGES],
            'changes.*.person_id' => ['required', 'integer', 'distinct'],
            'changes.*.stance' => ['sometimes', Rule::enum(Stance::class)],
            'changes.*.confidence' => ['sometimes', 'nullable', Rule::enum(Confidence::class)],
            'changes.*.source' => ['sometimes', 'nullable', Rule::enum(AssessmentSource::class)],
            'changes.*.note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $changes = array_map(fn (array $c) => new AssessmentChange(
            (int) $c['person_id'],
            isset($c['stance']) ? Stance::from($c['stance']) : null,
            array_key_exists('confidence', $c) ? $c['confidence'] : AssessmentChange::KEEP,
            array_key_exists('source', $c) ? $c['source'] : AssessmentChange::KEEP,
            array_key_exists('note', $c) ? $c['note'] : AssessmentChange::KEEP,
        ), $validated['changes']);

        try {
            return response()->json(app(AssessmentService::class)->apply($scenario, array_values($changes), $actor));
        } catch (ScenarioLockedException $e) {
            return response()->json(['message' => $e->getMessage()], 423);
        }
    }

    protected function undoBatch(Request $request, Scenario $scenario, Actor $actor): JsonResponse
    {
        Gate::authorize('assess', $scenario);

        $batchId = $request->validate(['batch_id' => ['required', 'uuid']])['batch_id'];

        try {
            $result = app(AssessmentService::class)->undo($scenario, $batchId, $actor);
        } catch (ScenarioLockedException $e) {
            return response()->json(['message' => $e->getMessage()], 423);
        }

        return response()->json([
            ...$result,
            'message' => $result['skipped'] === []
                ? __('tally.undone')
                : __('tally.undone_partly', ['count' => count($result['skipped'])]),
        ]);
    }
}
