<?php

namespace App\Http\Controllers\Guests;

use App\Comments\CommentService;
use App\Http\Controllers\Affairs\AffairDocumentController;
use App\Http\Controllers\Comments\PersonController;
use App\Http\Controllers\Concerns\ChangesAssessments;
use App\Http\Controllers\Concerns\ManagesScenarios;
use App\Http\Controllers\Concerns\ShowsMemberHistory;
use App\Http\Controllers\Concerns\StoresAffairComments;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PortraitController;
use App\Http\Presenters\AffairPage;
use App\Http\Presenters\ResultPage;
use App\Http\Presenters\VotePage;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\Comment;
use App\Models\Guest;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\Vote;
use App\Pdf\Gotenberg;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Everything a guest can do, all within their one affair (PLAN.md §7.4,
 * D-071). ResolveGuest has checked the guest; the policies check again.
 */
class GuestController extends Controller
{
    use ChangesAssessments, ManagesScenarios, ShowsMemberHistory, StoresAffairComments;

    public function affair(Request $request, Affair $affair, AffairPage $page): Response
    {
        Gate::authorize('view', $affair);

        return Inertia::render('affairs/Show', $page->props($affair->workspace, $affair, $this->guest($request)));
    }

    public function vote(Request $request, Affair $affair, Vote $vote, VotePage $page, ?Scenario $scenario = null): Response
    {
        Gate::authorize('view', $vote);

        if ($scenario !== null) {
            Gate::authorize('view', $scenario);
        }

        return Inertia::render('votes/Show', $page->props($affair->workspace, $affair, $vote, $this->guest($request), $scenario));
    }

    public function result(Request $request, Affair $affair, Result $result, ResultPage $page): Response
    {
        Gate::authorize('view', $result);

        return Inertia::render('results/Show', $page->props($affair, $result, $this->guest($request)));
    }

    public function scenarioSources(Request $request, Affair $affair, Vote $vote): JsonResponse
    {
        return $this->scenarioSourcesFor($request, $vote, $this->guest($request));
    }

    public function scenarios(Request $request, Affair $affair, Vote $vote): Response
    {
        return $this->scenarioListPage($request, $affair, $vote, $this->guest($request));
    }

    public function newScenario(Request $request, Affair $affair, Vote $vote): Response
    {
        return $this->createScenarioPage($request, $affair, $vote, $this->guest($request));
    }

    public function storeScenario(Request $request, Affair $affair, Vote $vote): RedirectResponse
    {
        $scenario = $this->createScenario($request, $vote, $this->guest($request));

        return to_route('guest.scenarios.show', [$affair, $vote, $scenario]);
    }

    public function updateScenario(Request $request, Affair $affair, Vote $vote, Scenario $scenario): RedirectResponse
    {
        $this->updateScenarioDetails($request, $scenario, $this->guest($request));

        return back();
    }

    public function destroyScenario(Request $request, Affair $affair, Vote $vote, Scenario $scenario): RedirectResponse
    {
        $this->deleteScenario($scenario, $this->guest($request));

        return to_route($request->boolean('list') ? 'guest.scenarios.index' : 'guest.votes.show', [$affair, $vote]);
    }

    public function assess(Request $request, Affair $affair, Vote $vote, Scenario $scenario): JsonResponse
    {
        return $this->applyChanges($request, $scenario, $this->guest($request));
    }

    public function undo(Request $request, Affair $affair, Vote $vote, Scenario $scenario): JsonResponse
    {
        return $this->undoBatch($request, $scenario, $this->guest($request));
    }

    public function history(Request $request, Affair $affair, Vote $vote, Scenario $scenario): JsonResponse
    {
        return $this->memberHistory($request, $scenario);
    }

    public function storeComment(Request $request, Affair $affair): RedirectResponse
    {
        return $this->storeAffairComment($request, $affair->workspace, $affair, $this->guest($request));
    }

    public function updateComment(Request $request, Affair $affair, Comment $comment, CommentService $comments): RedirectResponse
    {
        Gate::authorize('update', $comment);

        $body = $request->validate(['body' => ['required', 'array']])['body'];
        $comments->update($comment, $body, $this->guest($request));

        return back();
    }

    public function destroyComment(Request $request, Affair $affair, Comment $comment, CommentService $comments): RedirectResponse
    {
        Gate::authorize('delete', $comment);

        $comments->delete($comment, $this->guest($request));

        return back();
    }

    public function document(Affair $affair, AffairDocument $document, AffairDocumentController $documents): HttpResponse
    {
        return $documents->show($affair->workspace, $affair, $document);
    }

    public function documentMarkdown(Affair $affair, AffairDocument $document, AffairDocumentController $documents): HttpResponse
    {
        return $documents->markdown($affair->workspace, $affair, $document);
    }

    public function documentPdf(Affair $affair, AffairDocument $document, AffairDocumentController $documents, Gotenberg $gotenberg): HttpResponse|RedirectResponse
    {
        return $documents->pdf($affair->workspace, $affair, $document, $gotenberg);
    }

    /**
     * Interessenbindungen for the member dialog (D-100): public parliament
     * and Lobbywatch data.
     *
     * @return array<string, mixed>
     */
    public function interests(Request $request, Affair $affair): array
    {
        return PersonController::interestSummary($request);
    }

    public function portrait(Affair $affair, Person $person, PortraitController $portraits): HttpResponse
    {
        return $portraits($person);
    }

    private function guest(Request $request): Guest
    {
        /** @var Guest $guest */
        $guest = $request->user();

        return $guest;
    }
}
