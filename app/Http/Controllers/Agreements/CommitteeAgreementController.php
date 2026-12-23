<?php

namespace App\Http\Controllers\Agreements;

use App\Agreements\Acceptances;
use App\Agreements\Agreement;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Kommissions-Vereinbarung: five statements to confirm, then practical
 * cases that must all be answered correctly (D-102). The answers stay on the
 * server: the page asks `check` for each one.
 */
class CommitteeAgreementController extends Controller
{
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $document = Agreement::Committee->document();
        $acceptedAt = Acceptances::acceptedAt($user, Agreement::Committee);

        return Inertia::render('agreements/Committee', [
            'agreement' => [
                'title' => $document->title,
                'version' => $document->version,
                'draft' => $document->draft,
                'html' => $document->html,
                'statements' => $document->statements,
                'questions' => $document->questions(),
            ],
            'acceptedAt' => $acceptedAt?->toIso8601String(),
            'newVersion' => $acceptedAt === null && Acceptances::acceptedEarlier($user, Agreement::Committee),
            'twoFactor' => $user->hasConfirmedTwoFactor(),
        ]);
    }

    public function check(Request $request): JsonResponse
    {
        $cases = Agreement::Committee->document()->cases;
        $validated = $request->validate([
            'case' => ['required', 'integer', 'min:0', 'max:'.(count($cases) - 1)],
            'answer' => ['required', 'integer', 'min:0'],
        ]);
        $case = $cases[$validated['case']];

        return response()->json([
            'correct' => $case['correct'] === (int) $validated['answer'],
            'explanation' => $case['explanation'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $document = Agreement::Committee->document();
        $validated = $request->validate([
            'version' => ['required', 'integer'],
            'statements' => ['required', 'array', 'size:'.count($document->statements)],
            'statements.*' => ['accepted'],
            'answers' => ['required', 'array', 'size:'.count($document->cases)],
            'answers.*' => ['required', 'integer'],
        ], ['statements.*.accepted' => __('agreements.committee.confirm_all')]);

        if ((int) $validated['version'] !== $document->version) {
            throw ValidationException::withMessages(['version' => __('agreements.outdated')]);
        }

        foreach ($document->cases as $i => $case) {
            if ((int) ($validated['answers'][$i] ?? -1) !== $case['correct']) {
                throw ValidationException::withMessages(['answers' => __('agreements.committee.answers_wrong')]);
            }
        }

        /** @var User $user */
        $user = $request->user();
        Acceptances::accept($user, Agreement::Committee);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('agreements.committee.accepted')]);

        return redirect()->intended(route('committee-agreement.show'));
    }
}
