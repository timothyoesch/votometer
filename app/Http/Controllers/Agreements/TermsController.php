<?php

namespace App\Http\Controllers\Agreements;

use App\Agreements\Acceptances;
use App\Agreements\Agreement;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Nutzungsbedingungen: public to read, accepted once per version (D-102).
 */
class TermsController extends Controller
{
    public function show(Request $request): Response
    {
        $document = Agreement::Terms->document();
        $user = $request->user();
        $acceptedAt = $user instanceof User ? Acceptances::acceptedAt($user, Agreement::Terms) : null;

        return Inertia::render('agreements/Terms', [
            'agreement' => [
                'title' => $document->title,
                'version' => $document->version,
                'draft' => $document->draft,
                'html' => $document->html,
            ],
            'signedIn' => $user instanceof User,
            'acceptedAt' => $acceptedAt?->toIso8601String(),
            'newVersion' => $user instanceof User && $acceptedAt === null && Acceptances::acceptedEarlier($user, Agreement::Terms),
        ]);
    }

    public function accept(Request $request): RedirectResponse
    {
        $request->validate(['version' => ['required', 'integer']]);

        /** @var User $user */
        $user = $request->user();

        // Accepting a text you did not see is no acceptance.
        if ((int) $request->input('version') !== Agreement::Terms->version()) {
            return to_route('terms.show')->withErrors(['version' => __('agreements.outdated')]);
        }

        Acceptances::accept($user, Agreement::Terms);

        return redirect()->intended(route('dashboard'));
    }
}
