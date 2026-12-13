<?php

namespace App\Http\Controllers\Tally;

use App\Enums\AssessmentSource;
use App\Enums\Confidence;
use App\Enums\Stance;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioLockedException;
use App\Tally\ScenarioRoster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * JSON endpoints for the vote page: change assessments (one click or a mass
 * change, always one batch) and undo a batch.
 */
class AssessmentController extends Controller
{
    private const MAX_CHANGES = 250;

    public function update(Request $request, Workspace $workspace, Affair $affair, Vote $vote, AssessmentService $service): JsonResponse
    {
        $scenario = $this->scenario($vote);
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

        /** @var User $user */
        $user = $request->user();

        try {
            return response()->json($service->apply($scenario, array_values($changes), $user));
        } catch (ScenarioLockedException $e) {
            return response()->json(['message' => $e->getMessage()], 423);
        }
    }

    public function undo(Request $request, Workspace $workspace, Affair $affair, Vote $vote, AssessmentService $service): JsonResponse
    {
        $scenario = $this->scenario($vote);
        Gate::authorize('assess', $scenario);

        $batchId = $request->validate(['batch_id' => ['required', 'uuid']])['batch_id'];

        /** @var User $user */
        $user = $request->user();

        try {
            $result = $service->undo($scenario, $batchId, $user);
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

    private function scenario(Vote $vote): Scenario
    {
        // Phase 7 adds a scenario parameter; until then the main scenario.
        return app(ScenarioRoster::class)->mainScenario($vote);
    }
}
