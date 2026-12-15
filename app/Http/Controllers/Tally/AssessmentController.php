<?php

namespace App\Http\Controllers\Tally;

use App\Http\Controllers\Concerns\ChangesAssessments;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON endpoints for the vote page: change assessments and undo a batch.
 */
class AssessmentController extends Controller
{
    use ChangesAssessments;

    public function update(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->applyChanges($request, $scenario, $user);
    }

    public function undo(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->undoBatch($request, $scenario, $user);
    }
}
