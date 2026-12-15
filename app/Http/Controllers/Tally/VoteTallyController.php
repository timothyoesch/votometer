<?php

namespace App\Http\Controllers\Tally;

use App\Http\Controllers\Controller;
use App\Http\Presenters\VotePage;
use App\Models\Affair;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The vote page: roster, assessments of the main scenario (or another one)
 * and the count.
 */
class VoteTallyController extends Controller
{
    public function show(Request $request, Workspace $workspace, Affair $affair, Vote $vote, VotePage $page, ?Scenario $scenario = null): Response
    {
        Gate::authorize('view', $vote);

        if ($scenario !== null) {
            Gate::authorize('view', $scenario);
        }

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('votes/Show', $page->props($workspace, $affair, $vote, $user, $scenario));
    }
}
