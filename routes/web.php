<?php

use App\Http\Controllers\ActivationController;
use App\Http\Controllers\Affairs\AffairController;
use App\Http\Controllers\Affairs\AffairDocumentController;
use App\Http\Controllers\Affairs\AffairLabelController;
use App\Http\Controllers\Affairs\FollowController;
use App\Http\Controllers\Affairs\LabelController;
use App\Http\Controllers\Affairs\ResultController;
use App\Http\Controllers\Affairs\VoteController;
use App\Http\Controllers\Agreements\CommitteeAgreementController;
use App\Http\Controllers\Agreements\TermsController;
use App\Http\Controllers\Circles\CircleController;
use App\Http\Controllers\Comments\AffairOwnerController;
use App\Http\Controllers\Comments\CommentController;
use App\Http\Controllers\Comments\PersonController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Guests\GuestController;
use App\Http\Controllers\Guests\InviteLinkController;
use App\Http\Controllers\Guests\JoinController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\Notifications\ManageController as ManageNotificationsController;
use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\PortraitController;
use App\Http\Controllers\Public\AffairController as PublicAffairController;
use App\Http\Controllers\Public\PersonController as PublicPersonController;
use App\Http\Controllers\Public\PortraitController as PublicPortraitController;
use App\Http\Controllers\Public\ResultController as PublicResultController;
use App\Http\Controllers\Public\SubscriptionController;
use App\Http\Controllers\Results\WorkspaceResultController;
use App\Http\Controllers\Tally\AssessmentController;
use App\Http\Controllers\Tally\CommitteeController;
use App\Http\Controllers\Tally\OfficialResultController;
use App\Http\Controllers\Tally\PrintController;
use App\Http\Controllers\Tally\ScenarioController;
use App\Http\Controllers\Tally\VoteTallyController;
use App\Http\Controllers\Tasks\ConversationController;
use App\Http\Controllers\Tasks\TaskController;
use App\Http\Controllers\WelcomeController;
use App\Http\Controllers\Workspaces\DataController;
use App\Http\Controllers\Workspaces\TrashController;
use App\Http\Controllers\Workspaces\WorkspaceController;
use App\Http\Controllers\Workspaces\WorkspaceInvitationController;
use App\Http\Controllers\Workspaces\WorkspaceMemberController;
use App\Parliament\Public\PublicAffairs;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class)->name('home');

// Portraits for the public pages (D-109): a list shows ~250 at once, so they
// have a limit of their own and don't use up the one for pages.
Route::get('portraets/{personNumber}', PublicPortraitController::class)->whereNumber('personNumber')
    ->middleware('throttle:public-portraits')->name('public.portraits.show');

// Public pages (D-109): official data only, for everyone, also logged out.
Route::middleware('throttle:public')->name('public.')->group(function () {
    Route::get('geschaeft', [PublicAffairController::class, 'lookup'])->name('lookup');
    Route::get('geschaeft/{shortNumber}', [PublicAffairController::class, 'show'])->where('shortNumber', PublicAffairs::SHORT_NUMBER)->name('affairs.show');
    Route::get('geschaeft/{shortNumber}/resultat/{key}', [PublicResultController::class, 'show'])
        ->where(['shortNumber' => PublicAffairs::SHORT_NUMBER, 'key' => '(nr|sr)-\d+'])->name('results.show');
    Route::get('resultat/{key}', [PublicResultController::class, 'resolve'])->where('key', '(nr|sr)-\d+')->name('results.resolve');
    Route::get('ratsmitglieder', [PublicPersonController::class, 'index'])->name('people.index');
    Route::get('ratsmitglied/{personNumber}', [PublicPersonController::class, 'show'])->whereNumber('personNumber')->name('people.show');

    Route::post('geschaeft/{shortNumber}/abonnieren', [SubscriptionController::class, 'store'])
        ->where('shortNumber', PublicAffairs::SHORT_NUMBER)->middleware('throttle:5,1')->name('subscriptions.store');
    Route::get('abonnement/{token}/bestaetigen', [SubscriptionController::class, 'confirmShow'])->name('subscriptions.confirm');
    Route::post('abonnement/{token}/bestaetigen', [SubscriptionController::class, 'confirm'])->name('subscriptions.confirm.store');
    Route::get('abonnement/{subscription}/abmelden', [SubscriptionController::class, 'unsubscribeShow'])->whereNumber('subscription')->middleware('signed')->name('subscriptions.unsubscribe');
    Route::post('abonnement/{subscription}/abmelden', [SubscriptionController::class, 'unsubscribe'])->whereNumber('subscription')->middleware('signed')->name('subscriptions.unsubscribe.store');
});

// Public to read; accepting needs an account (D-102).
Route::get('nutzungsbedingungen', [TermsController::class, 'show'])->name('terms.show');

// Invitation links from e-mails (signed in or not).
Route::middleware('throttle:30,1')->group(function () {
    Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('invitations/{token}/register', [InvitationController::class, 'register'])
        ->middleware(['guest', 'throttle:6,1'])
        ->name('invitations.register');
});

// Activation links that super admins copy (D-093).
Route::middleware(['guest', 'throttle:30,1'])->group(function () {
    Route::get('activate/{token}', [ActivationController::class, 'show'])->name('activation.show');
    Route::post('activate', [ActivationController::class, 'store'])->middleware('throttle:6,1')->name('activation.store');
});

// The preferences behind the link in every e-mail: signed, no login (D-107).
Route::middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('benachrichtigungen/{user}', [ManageNotificationsController::class, 'show'])->name('notifications.manage');
    Route::post('benachrichtigungen/{user}', [ManageNotificationsController::class, 'update'])->name('notifications.manage.update');
});

// Invite links for guests without an account (PLAN.md §7.4).
Route::get('join/{token}', [JoinController::class, 'show'])->middleware('throttle:30,1')->name('join.show');
Route::post('join/{token}', [JoinController::class, 'store'])->middleware('throttle:10,1')->name('join.store');

// All a guest can reach: their one affair (ResolveGuest). The routes under
// /w/{workspace} stay closed to guests.
Route::prefix('guest/{affair}')
    ->middleware('guest-of-affair')
    ->scopeBindings()
    ->name('guest.')
    ->group(function () {
        Route::get('/', [GuestController::class, 'affair'])->name('affair');
        Route::get('results/{result}', [GuestController::class, 'result'])->name('results.show');
        Route::get('votes/{vote}', [GuestController::class, 'vote'])->name('votes.show');
        Route::get('votes/{vote}/scenarios', [GuestController::class, 'scenarios'])->name('scenarios.index');
        Route::get('votes/{vote}/scenarios/create', [GuestController::class, 'newScenario'])->name('scenarios.create');
        Route::get('votes/{vote}/scenarios/sources', [GuestController::class, 'scenarioSources'])->middleware('throttle:120,1')->name('scenarios.sources');
        Route::post('votes/{vote}/scenarios', [GuestController::class, 'storeScenario'])->middleware('throttle:10,1')->name('scenarios.store');
        Route::get('votes/{vote}/scenarios/{scenario}', [GuestController::class, 'vote'])->name('scenarios.show');
        Route::patch('votes/{vote}/scenarios/{scenario}', [GuestController::class, 'updateScenario'])->name('scenarios.update');
        Route::delete('votes/{vote}/scenarios/{scenario}', [GuestController::class, 'destroyScenario'])->name('scenarios.destroy');
        Route::post('votes/{vote}/scenarios/{scenario}/assessments', [GuestController::class, 'assess'])
            ->middleware('throttle:assessments')->name('assessments.update');
        Route::post('votes/{vote}/scenarios/{scenario}/assessments/undo', [GuestController::class, 'undo'])
            ->middleware('throttle:assessments')->name('assessments.undo');
        Route::get('votes/{vote}/scenarios/{scenario}/history', [GuestController::class, 'history'])->name('history');
        Route::post('comments', [GuestController::class, 'storeComment'])->middleware('throttle:30,1')->name('comments.store');
        Route::patch('comments/{comment}', [GuestController::class, 'updateComment'])->name('comments.update');
        Route::delete('comments/{comment}', [GuestController::class, 'destroyComment'])->name('comments.destroy');
        Route::get('documents/{document}', [GuestController::class, 'document'])->name('documents.show');
        Route::get('documents/{document}/markdown', [GuestController::class, 'documentMarkdown'])->name('documents.markdown');
        Route::get('documents/{document}/pdf', [GuestController::class, 'documentPdf'])->middleware('throttle:10,1')->name('documents.pdf');
        Route::get('portraits/{person}', [GuestController::class, 'portrait'])->withoutScopedBindings()->name('portraits.show');
        Route::get('interests', [GuestController::class, 'interests'])->name('interests');
    });

// No «verified» here: accounts from a copied invitation link use their
// workspace before confirming the address. What needs a confirmed address
// checks it itself: creating a workspace, becoming owner, joining another
// workspace through a copied link (D-092).
Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])
        ->middleware('throttle:6,1')
        ->name('invitations.accept');

    Route::post('nutzungsbedingungen', [TermsController::class, 'accept'])->middleware('throttle:6,1')->name('terms.accept');

    Route::middleware(['terms.accepted', 'two-factor.required'])->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // The bell (D-107).
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');

        // Per person, not per workspace: one Vereinbarung for all Kreise (D-102).
        Route::get('kommissions-vereinbarung', [CommitteeAgreementController::class, 'show'])->name('committee-agreement.show');
        Route::post('kommissions-vereinbarung/check', [CommitteeAgreementController::class, 'check'])->middleware('throttle:60,1')->name('committee-agreement.check');
        Route::post('kommissions-vereinbarung', [CommitteeAgreementController::class, 'store'])->middleware('throttle:10,1')->name('committee-agreement.store');

        // Global parliament data (not workspace-scoped).
        Route::get('portraits/{person}', PortraitController::class)->name('portraits.show');

        Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
        Route::post('workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');

        // Everything inside a workspace. Non-members get 404 (ResolveWorkspace);
        // child models must belong to the workspace (scopeBindings).
        Route::prefix('w/{workspace}')
            ->middleware('workspace')
            ->scopeBindings()
            ->name('workspaces.')
            ->group(function () {
                Route::get('/', [WorkspaceController::class, 'show'])->name('show');
                Route::get('settings', [WorkspaceController::class, 'edit'])->name('edit');
                Route::patch('settings', [WorkspaceController::class, 'update'])->name('update');

                Route::get('members', [WorkspaceMemberController::class, 'index'])->name('members.index');
                Route::patch('members/{member}', [WorkspaceMemberController::class, 'update'])->name('members.update');
                Route::delete('members/{member}', [WorkspaceMemberController::class, 'destroy'])->name('members.destroy');

                // Kreise for Kommissionsarbeit (D-102).
                Route::get('circles', [CircleController::class, 'index'])->name('circles.index');
                Route::post('circles', [CircleController::class, 'store'])->name('circles.store');
                Route::patch('circles/{circle}', [CircleController::class, 'update'])->name('circles.update');
                Route::delete('circles/{circle}', [CircleController::class, 'destroy'])->name('circles.destroy');
                Route::post('circles/{circle}/members', [CircleController::class, 'addMember'])->name('circles.members.store');
                Route::delete('circles/{circle}/members/{member}', [CircleController::class, 'removeMember'])->name('circles.members.destroy');

                Route::get('affairs', [AffairController::class, 'index'])->name('affairs.index');

                // All results, and «Resultat importieren» without the affair (D-095).
                Route::get('results', [WorkspaceResultController::class, 'index'])->name('results.index');
                Route::get('results/import', [WorkspaceResultController::class, 'create'])->name('results.create');
                Route::post('results/lookup', [WorkspaceResultController::class, 'lookup'])->middleware('throttle:30,1')->name('results.lookup');
                Route::post('results/import', [WorkspaceResultController::class, 'store'])->middleware('throttle:10,1')->name('results.store');

                Route::get('affairs/create', [AffairController::class, 'create'])->name('affairs.create');
                Route::get('affairs/options', [AffairController::class, 'options'])->middleware('throttle:120,1')->name('affairs.options');
                Route::post('affairs', [AffairController::class, 'store'])->name('affairs.store');
                Route::post('affairs/import', [AffairController::class, 'import'])->middleware('throttle:20,1')->name('affairs.import');
                Route::get('affairs/{affair}', [AffairController::class, 'show'])->name('affairs.show');
                Route::get('affairs/{affair}/edit', [AffairController::class, 'edit'])->name('affairs.edit');
                Route::patch('affairs/{affair}', [AffairController::class, 'update'])->name('affairs.update');
                Route::delete('affairs/{affair}', [AffairController::class, 'destroy'])->name('affairs.destroy');
                Route::post('affairs/{affair}/resync', [AffairController::class, 'resync'])->middleware('throttle:10,1')->name('affairs.resync');

                Route::get('affairs/{affair}/votes/create', [VoteController::class, 'create'])->name('affairs.votes.create');
                Route::get('affairs/{affair}/votes/{vote}', [VoteTallyController::class, 'show'])->name('affairs.votes.show');

                // Scenarios of a vote (Phase 7) and their assessments (Phase 4).
                Route::prefix('affairs/{affair}/votes/{vote}/scenarios')->name('affairs.votes.scenarios.')->group(function () {
                    Route::get('/', [ScenarioController::class, 'index'])->name('index');
                    Route::get('create', [ScenarioController::class, 'create'])->name('create');
                    Route::post('/', [ScenarioController::class, 'store'])->name('store');
                    Route::get('sources', [ScenarioController::class, 'sources'])->middleware('throttle:120,1')->name('sources');
                    Route::get('{scenario}', [VoteTallyController::class, 'show'])->name('show');
                    Route::patch('{scenario}', [ScenarioController::class, 'update'])->name('update');
                    Route::delete('{scenario}', [ScenarioController::class, 'destroy'])->name('destroy');
                    Route::post('{scenario}/main', [ScenarioController::class, 'setMain'])->name('main');
                    Route::post('{scenario}/lock', [ScenarioController::class, 'lock'])->name('lock');
                    Route::post('{scenario}/unlock', [ScenarioController::class, 'unlock'])->name('unlock');
                    Route::post('{scenario}/verify', [ScenarioController::class, 'verify'])->name('verify');
                    Route::get('{scenario}/history', [ScenarioController::class, 'history'])->name('history');
                    Route::post('{scenario}/assessments', [AssessmentController::class, 'update'])
                        ->middleware('throttle:assessments')->name('assessments.update');
                    Route::post('{scenario}/assessments/undo', [AssessmentController::class, 'undo'])
                        ->middleware('throttle:assessments')->name('assessments.undo');
                });
                // Official results of the affair (D-082). "candidates", "lookup" and "store" ask the parliament services.
                Route::get('affairs/{affair}/results/create', [ResultController::class, 'create'])->name('affairs.results.create');
                Route::post('affairs/{affair}/results/lookup', [ResultController::class, 'lookup'])->middleware('throttle:30,1')->name('affairs.results.lookup');
                Route::get('affairs/{affair}/results/candidates', [ResultController::class, 'candidates'])->middleware('throttle:30,1')->name('affairs.results.candidates');
                Route::post('affairs/{affair}/results', [ResultController::class, 'store'])->middleware('throttle:10,1')->name('affairs.results.store');
                Route::get('affairs/{affair}/results/{result}', [ResultController::class, 'show'])->name('affairs.results.show');
                Route::patch('affairs/{affair}/results/{result}', [ResultController::class, 'update'])->name('affairs.results.update');
                Route::delete('affairs/{affair}/results/{result}', [ResultController::class, 'destroy'])->name('affairs.results.destroy');
                // The result a vote is compared with.
                Route::put('affairs/{affair}/votes/{vote}/result', [OfficialResultController::class, 'update'])->name('affairs.votes.result.update');
                Route::delete('affairs/{affair}/votes/{vote}/result', [OfficialResultController::class, 'destroy'])->name('affairs.votes.result.destroy');
                // Print view and PDF (D-108).
                Route::get('affairs/{affair}/votes/{vote}/print', [PrintController::class, 'show'])->name('affairs.votes.print');
                Route::get('affairs/{affair}/votes/{vote}/print/pdf', [PrintController::class, 'pdf'])->middleware('throttle:10,1')->name('affairs.votes.print.pdf');
                // Kommissions-Entscheide (D-106).
                Route::post('affairs/{affair}/votes/{vote}/substitutions', [CommitteeController::class, 'storeSubstitution'])->name('affairs.votes.substitutions.store');
                Route::delete('affairs/{affair}/votes/{vote}/substitutions', [CommitteeController::class, 'destroySubstitution'])->name('affairs.votes.substitutions.destroy');
                Route::put('affairs/{affair}/votes/{vote}/presiding', [CommitteeController::class, 'presiding'])->name('affairs.votes.presiding.update');
                Route::put('affairs/{affair}/votes/{vote}/committee-result', [CommitteeController::class, 'updateResult'])->name('affairs.votes.committee-result.update');
                Route::delete('affairs/{affair}/votes/{vote}/committee-result', [CommitteeController::class, 'destroyResult'])->name('affairs.votes.committee-result.destroy');
                Route::post('affairs/{affair}/votes', [VoteController::class, 'store'])->name('affairs.votes.store');
                Route::get('affairs/{affair}/votes/{vote}/edit', [VoteController::class, 'edit'])->name('affairs.votes.edit');
                Route::patch('affairs/{affair}/votes/{vote}', [VoteController::class, 'update'])->name('affairs.votes.update');
                Route::delete('affairs/{affair}/votes/{vote}', [VoteController::class, 'destroy'])->name('affairs.votes.destroy');
                Route::post('affairs/{affair}/votes/{vote}/move', [VoteController::class, 'move'])->name('affairs.votes.move');

                Route::post('affairs/{affair}/documents', [AffairDocumentController::class, 'store'])->name('affairs.documents.store');
                Route::get('affairs/{affair}/documents/{document}', [AffairDocumentController::class, 'show'])->name('affairs.documents.show');
                // Text documents (D-098).
                Route::put('affairs/{affair}/documents/{document}', [AffairDocumentController::class, 'update'])->middleware('throttle:60,1')->name('affairs.documents.update');
                Route::post('affairs/{affair}/documents/{document}/versions/{version}/restore', [AffairDocumentController::class, 'restore'])
                    ->whereNumber('version')->name('affairs.documents.restore');
                Route::put('affairs/{affair}/documents/{document}/briefing', [AffairDocumentController::class, 'briefing'])->name('affairs.documents.briefing');
                Route::get('affairs/{affair}/documents/{document}/markdown', [AffairDocumentController::class, 'markdown'])->name('affairs.documents.markdown');
                Route::get('affairs/{affair}/documents/{document}/pdf', [AffairDocumentController::class, 'pdf'])->middleware('throttle:10,1')->name('affairs.documents.pdf');
                Route::delete('affairs/{affair}/documents/{document}', [AffairDocumentController::class, 'destroy'])->name('affairs.documents.destroy');

                // Invite links and guests (Phase 5).
                Route::post('affairs/{affair}/invite-links', [InviteLinkController::class, 'store'])->middleware('throttle:20,1')->name('affairs.invite-links.store');
                Route::delete('affairs/{affair}/invite-links/{inviteLink}', [InviteLinkController::class, 'destroy'])->name('affairs.invite-links.destroy');
                Route::post('affairs/{affair}/guests/{guest}/ban', [InviteLinkController::class, 'ban'])->name('affairs.guests.ban');
                Route::post('affairs/{affair}/guests/{guest}/unban', [InviteLinkController::class, 'unban'])->name('affairs.guests.unban');

                // Comments and contact logs (Phase 8).
                Route::post('affairs/{affair}/comments', [CommentController::class, 'store'])->middleware('throttle:60,1')->name('affairs.comments.store');
                Route::patch('comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
                Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
                Route::put('affairs/{affair}/owners', [AffairOwnerController::class, 'update'])->name('affairs.owners.update');
                Route::get('affairs/{affair}/hints', [PersonController::class, 'hints'])->name('affairs.hints');
                Route::get('affairs/{affair}/interests', [PersonController::class, 'interests'])->name('affairs.interests');
                // Persons are global parliament data: no scoped binding; the
                // page only shows what the current workspace knows.
                Route::get('people', [PersonController::class, 'index'])->name('people.index');
                Route::get('people/{person}', [PersonController::class, 'show'])->withoutScopedBindings()->name('people.show');
                Route::post('people/{person}/comments', [CommentController::class, 'storeForPerson'])
                    ->withoutScopedBindings()->middleware('throttle:60,1')->name('people.comments.store');

                Route::put('affairs/{affair}/labels', [AffairLabelController::class, 'update'])->name('affairs.labels.update');
                // Export and deletion (D-111), owners only.
                Route::get('daten', [DataController::class, 'show'])->name('data.show');
                Route::post('daten/export', [DataController::class, 'export'])->middleware('throttle:5,1')->name('exports.store');
                Route::get('daten/export/{export}', [DataController::class, 'download'])->middleware('signed')->name('exports.download');
                Route::delete('daten', [DataController::class, 'destroy'])->middleware('throttle:5,1')->name('data.destroy');
                // Trash (D-111).
                Route::get('papierkorb', [TrashController::class, 'index'])->name('trash.index');
                Route::post('papierkorb/{item}/wiederherstellen', [TrashController::class, 'restore'])->name('trash.restore');
                Route::delete('papierkorb/{item}', [TrashController::class, 'destroy'])->name('trash.destroy');
                // Tasks and «Meine Gespräche» (D-108).
                Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
                Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
                Route::patch('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
                Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
                Route::get('gespraeche', ConversationController::class)->name('conversations.index');
                // Follow: new comments go into the digest (D-107).
                Route::post('affairs/{affair}/follow', [FollowController::class, 'store'])->name('affairs.follow.store');
                Route::delete('affairs/{affair}/follow', [FollowController::class, 'destroy'])->name('affairs.follow.destroy');
                Route::get('labels', [LabelController::class, 'index'])->name('labels.index');
                Route::post('labels', [LabelController::class, 'store'])->name('labels.store');
                Route::patch('labels/{label}', [LabelController::class, 'update'])->name('labels.update');
                Route::delete('labels/{label}', [LabelController::class, 'destroy'])->name('labels.destroy');

                Route::post('invitations', [WorkspaceInvitationController::class, 'store'])->name('invitations.store');
                Route::delete('invitations/{invitation}', [WorkspaceInvitationController::class, 'destroy'])->name('invitations.destroy');
                Route::post('invitations/{invitation}/link', [WorkspaceInvitationController::class, 'link'])->middleware('throttle:20,1')->name('invitations.link');
            });
    });
});

require __DIR__.'/settings.php';
