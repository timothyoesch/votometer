<?php

use App\Enums\Council;
use App\Enums\Stance;
use App\Enums\WorkspaceRole;
use App\Events\AssessmentsChanged;
use App\Events\GuestAccessEnded;
use App\Guests\GuestService;
use App\Guests\GuestSession;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Comment;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Parliament\Canton;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialVote;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use App\Tally\ScenarioService;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

const BROWSER = 'browserbrowserbrowserbrowserbrowserbrowserbrowse';
const LINK = 'linklinklinklinklinklinklinklinklinklinklinklink';

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor, ['name' => 'Eva Editor']);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id, 'title' => 'Unser Geschäft']);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => '2026-12-12']);
    $canton = Canton::query()->create(['parl_number' => 1, 'abbreviation' => 'ZH', 'name_de' => 'Zürich']);
    $this->person = CouncilMembership::factory()->create(['council' => Council::NR, 'canton_id' => $canton->id])->person;
    $this->scenario = app(ScenarioRoster::class)->mainScenario($this->vote);
    $this->link = InviteLink::factory()->forAffair($this->affair)->withToken(LINK)->create(['created_by' => $this->editor->id]);
});

/** Requests come from the guest's browser, without a login. */
function asGuest(?InviteLink $link = null, string $browser = BROWSER): Guest
{
    $guest = Guest::factory()->through($link ?? test()->link)->withSession($browser)->create();
    // withCredentials: JSON test requests send no cookies otherwise.
    test()->withCredentials()->withCookie(GuestSession::COOKIE, $browser);

    return $guest;
}

function joinAs(string $name, string $browser = BROWSER, string $token = LINK): TestResponse
{
    return test()->withCookie(GuestSession::COOKIE, $browser)->post(route('join.store', $token), ['name' => $name]);
}

function guestAssess(string $stance = 'yes', ?Scenario $scenario = null): TestResponse
{
    $scenario ??= test()->scenario;

    return test()->postJson(route('guest.assessments.update', [test()->affair, test()->vote, $scenario]), [
        'changes' => [['person_id' => test()->person->id, 'stance' => $stance]],
    ]);
}

function guestComment(array $data = [], ?Affair $affair = null): TestResponse
{
    $affair ??= test()->affair;

    return test()->post(route('guest.comments.store', $affair), [
        'subject_type' => 'affair', 'subject_id' => $affair->id, 'kind' => 'note', 'body' => textBody('Hallo'), ...$data,
    ]);
}

function textBody(string $text): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

function commentBy(User $author, array $attributes): Comment
{
    $comment = new Comment(['kind' => 'note', 'body_json' => textBody('x'), 'body_html' => '<p>x</p>', 'body_text' => 'x', ...$attributes]);
    $comment->workspace_id = test()->workspace->id;
    $comment->setActor('author', $author);
    $comment->save();

    return $comment;
}

describe('joining', function () {
    it('asks for a name and lands on the affair, without an account', function () {
        $this->get(route('join.show', LINK))->assertOk()->assertInertia(fn ($page) => $page
            ->component('guests/Join')->where('status', 'join')->where('affair.title', 'Unser Geschäft')->where('invitedBy', 'Eva Editor'));

        $response = $this->post(route('join.store', LINK), ['name' => '  Gina ']);
        $response->assertRedirect(route('guest.affair', $this->affair));

        $cookie = $response->getCookie(GuestSession::COOKIE);
        $guest = Guest::query()->sole();
        expect($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->getSameSite())->toBe('lax')
            ->and($guest->session_token_hash)->toBe(hash('sha256', $cookie->getValue()))
            ->and($guest->display_name)->toBe('Gina')
            ->and($this->link->refresh()->use_count)->toBe(1)
            ->and(Activity::query()->where('event', 'guest.joined')->sole()->causer_id)->toBe($guest->id);

        $this->withCookie(GuestSession::COOKIE, $cookie->getValue())->get(route('guest.affair', $this->affair))
            ->assertOk()->assertInertia(fn ($page) => $page->component('affairs/Show')->where('guest.name', 'Gina'));
    });

    it('requires a name', function () {
        $this->post(route('join.store', LINK), ['name' => ' '])->assertSessionHasErrors('name');
        expect(Guest::query()->count())->toBe(0);
    });

    it('stops at the maximum number of guests', function () {
        $this->link->update(['max_uses' => 2]);

        joinAs('Eins', str_repeat('a', 48))->assertRedirect(route('guest.affair', $this->affair));
        joinAs('Zwei', str_repeat('b', 48))->assertRedirect(route('guest.affair', $this->affair));
        joinAs('Drei', str_repeat('c', 48))->assertSessionHasErrors('name');

        expect(Guest::query()->count())->toBe(2)->and($this->link->refresh()->use_count)->toBe(2);
        // The two who are in can still use the link.
        $this->withCookie(GuestSession::COOKIE, str_repeat('a', 48))->get(route('join.show', LINK))->assertRedirect(route('guest.affair', $this->affair));
    });

    it('takes the last seat in the database, not from the loaded link', function () {
        $this->link->update(['max_uses' => 1]);
        // Two requests that loaded the link while a seat was free.
        $first = InviteLink::query()->sole();
        $second = InviteLink::query()->sole();

        app(GuestService::class)->join($first, 'Eins', str_repeat('a', 48));

        expect(fn () => app(GuestService::class)->join($second, 'Zwei', str_repeat('b', 48)))->toThrow('ungültig');
        expect(Guest::query()->count())->toBe(1);
    });

    it('counts the same browser once', function () {
        joinAs('Gina');
        joinAs('Gina');
        expect($this->link->refresh()->use_count)->toBe(1)->and(Guest::query()->count())->toBe(1);
    });

    it('moves a guest to a second link with another role', function () {
        $this->link->forceFill(['role' => WorkspaceRole::Viewer])->save();
        joinAs('Gina');
        InviteLink::factory()->forAffair($this->affair)->withToken(str_repeat('z', 48))->create();

        joinAs('Gina', token: str_repeat('z', 48))->assertRedirect();

        expect(Guest::query()->sole()->inviteLink->role)->toBe(WorkspaceRole::Editor);
    });

    it('refuses new guests after the expiry, but keeps existing ones', function () {
        asGuest();
        $this->link->update(['expires_at' => now()->subMinute()]);

        $this->get(route('guest.affair', $this->affair))->assertOk();
        $this->withCookie(GuestSession::COOKIE, str_repeat('n', 48))->get(route('join.show', LINK))->assertInertia(fn ($page) => $page->where('status', 'invalid')->missing('affair'));
        joinAs('Neu', str_repeat('n', 48))->assertSessionHasErrors('name');
    });

    it('shows nothing about the affair for an unknown link', function () {
        $this->get(route('join.show', str_repeat('q', 48)))->assertOk()->assertInertia(fn ($page) => $page->where('status', 'invalid')->missing('affair'));
        $this->post(route('join.store', str_repeat('q', 48)), ['name' => 'Gina'])->assertNotFound();
    });

    it('sends members to the normal page', function () {
        $this->actingAs($this->editor, 'web')->get(route('join.show', LINK))
            ->assertRedirect(route('workspaces.affairs.show', [$this->workspace, $this->affair]));
    });
});

describe('what a guest can do', function () {
    it('shows the whole affair, with contact logs and assessment notes', function () {
        commentBy($this->editor, ['affair_id' => $this->affair->id, 'commentable_type' => 'person', 'commentable_id' => (string) $this->person->id, 'kind' => 'contact_log', 'contact_date' => '2026-12-10', 'contact_channel' => 'phone']);
        app(AssessmentService::class)->apply($this->scenario, [new AssessmentChange($this->person->id, note: 'Am Telefon unsicher')], $this->editor);
        asGuest();

        $this->get(route('guest.affair', $this->affair))->assertOk()->assertInertia(fn ($page) => $page
            ->has('comments', 1)->where('comments.0.kind', 'contact_log')
            ->where('can.update', false)->where('can.manageGuests', false)->where('can.comment', true)
            ->where('inviteLinks', [])->where('mentionable', [])->where('workspaces', [])->where('currentWorkspace', null));
        $this->get(route('guest.votes.show', [$this->affair, $this->vote]))->assertOk()->assertInertia(fn ($page) => $page
            ->component('votes/Show')->where('assessments.0.note', 'Am Telefon unsicher')
            ->where('can.assess', true)->where('can.createScenario', true)->where('can.lock', false)->where('can.update', false)->where('can.verify', false)->where('can.assignOwners', false));
    });

    it('attributes changes to the guest', function () {
        $guest = asGuest();

        $batch = guestAssess('lean_yes')->assertOk()->json('batch_id');

        $event = AssessmentEvent::query()->sole();
        expect([$event->actor_type, $event->actor_id, $event->new_stance])->toBe(['guest', $guest->id, 'lean_yes'])
            ->and(Assessment::query()->sole()->updated_by_type)->toBe('guest');

        // Members see the guest's name in the history; so does the guest.
        $this->getJson(route('guest.history', [$this->affair, $this->vote, $this->scenario, 'person' => $this->person->id]))
            ->assertOk()->assertJsonPath('events.0.by', 'Gina Gast (Gast)');
        $this->postJson(route('guest.assessments.undo', [$this->affair, $this->vote, $this->scenario]), ['batch_id' => $batch])->assertOk();
        expect(Assessment::query()->sole()->stance->value)->toBe('unknown');
    });

    it('lets viewer guests read and comment, not assess', function () {
        $this->link->forceFill(['role' => WorkspaceRole::Viewer])->save();
        asGuest();

        guestAssess()->assertForbidden();
        guestComment()->assertRedirect()->assertSessionHasNoErrors();
        // Nor through a contact log with a resulting stance.
        guestComment([
            'subject_type' => 'person', 'subject_id' => (string) $this->person->id, 'kind' => 'contact_log', 'contact_date' => today()->toDateString(),
            'contact_channel' => 'phone', 'resulting_stance' => 'yes', 'resulting_vote_id' => $this->vote->id,
        ])->assertSessionHasErrors('resulting_stance');
        expect(Comment::query()->count())->toBe(1)->and(AssessmentEvent::query()->count())->toBe(0);
    });

    it('lets guests edit and delete their own comments only', function () {
        $theirs = commentBy($this->editor, ['affair_id' => $this->affair->id, 'commentable_type' => 'affair', 'commentable_id' => $this->affair->id]);
        $guest = asGuest();
        guestComment();
        $own = Comment::query()->where('author_type', 'guest')->sole();

        $this->patch(route('guest.comments.update', [$this->affair, $own]), ['body' => textBody('Neu')])->assertRedirect();
        $this->patch(route('guest.comments.update', [$this->affair, $theirs]), ['body' => textBody('Neu')])->assertForbidden();
        $this->delete(route('guest.comments.destroy', [$this->affair, $theirs]))->assertForbidden();
        $this->delete(route('guest.comments.destroy', [$this->affair, $own]))->assertRedirect();

        expect($theirs->refresh()->body_text)->toBe('x')
            ->and(Activity::query()->where('event', 'comment.deleted')->sole()->causer_id)->toBe($guest->id);
    });

    it('does not let guests mention members, so no e-mail goes out', function () {
        Notification::fake();
        asGuest();
        $body = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'mention', 'attrs' => ['id' => $this->editor->id, 'label' => 'Eva']]]]]];

        guestComment(['body' => $body])->assertRedirect();
        expect(DB::table('comment_mentions')->count())->toBe(0);
        Notification::assertNothingSent();
    });
});

describe('scenarios', function () {
    beforeEach(function () {
        $this->other = app(ScenarioService::class)->create($this->vote, 'Pessimistisch', $this->editor, $this->scenario);
    });

    it('shows all scenarios and the comments about them', function () {
        commentBy($this->editor, ['affair_id' => $this->affair->id, 'commentable_type' => 'scenario', 'commentable_id' => $this->other->id]);
        asGuest();

        $this->get(route('guest.votes.show', [$this->affair, $this->vote]))->assertOk()->assertInertia(fn ($page) => $page
            ->has('scenarios', 2)->where('scenario.id', $this->scenario->id)->has('comments', 1));
        $this->get(route('guest.scenarios.show', [$this->affair, $this->vote, $this->other]))->assertOk()->assertInertia(fn ($page) => $page
            ->component('votes/Show')->where('scenario.name', 'Pessimistisch')->where('can.assess', true)
            // Someone else's scenario, and decisions for members.
            ->where('can.update', false)->where('can.delete', false)->where('can.setMain', false)->where('can.lock', false)->where('can.verify', false));
        $this->get(route('guest.scenarios.index', [$this->affair, $this->vote, 'compare' => [$this->scenario->id, $this->other->id]]))->assertOk()->assertInertia(fn ($page) => $page
            ->component('votes/Scenarios')->where('compare', [$this->scenario->id, $this->other->id])
            ->where('scenarios.1.can', ['update' => false, 'setMain' => false, 'lock' => false, 'unlock' => false, 'verify' => false, 'delete' => false]));
        guestComment(['subject_type' => 'scenario', 'subject_id' => $this->other->id])->assertSessionHasNoErrors();
        guestAssess('no', $this->other)->assertOk();
        expect($this->other->assessments()->sole()->stance)->toBe(Stance::No)
            ->and($this->scenario->assessments()->sole()->stance)->toBe(Stance::Unknown);
    });

    it('lets guests branch a locked scenario and manage their own', function () {
        app(ScenarioService::class)->lock($this->scenario, $this->editor);
        $guest = asGuest();
        guestAssess()->assertForbidden();

        $response = $this->post(route('guest.scenarios.store', [$this->affair, $this->vote]), ['name' => 'Ginas Variante', 'branch_from' => $this->scenario->id]);
        $own = Scenario::query()->where('name', 'Ginas Variante')->sole();
        $response->assertRedirect(route('guest.scenarios.show', [$this->affair, $this->vote, $own]));
        expect($own->created_by_guest_id)->toBe($guest->id)->and($own->created_by)->toBeNull()
            ->and(Activity::query()->where('event', 'scenario.created')->where('subject_id', $own->id)->sole()->causer_id)->toBe($guest->id);

        guestAssess('yes', $own)->assertOk();
        $this->patch(route('guest.scenarios.update', [$this->affair, $this->vote, $own]), ['name' => 'Neu'])->assertRedirect();
        expect($own->refresh()->name)->toBe('Neu');
        $this->delete(route('guest.scenarios.destroy', [$this->affair, $this->vote, $own]))->assertRedirect(route('guest.votes.show', [$this->affair, $this->vote]));
        expect($own->refresh()->trashed())->toBeTrue();
    });

    it('does not let guests rename or delete other scenarios', function () {
        asGuest();
        $theirs = asGuest(browser: str_repeat('x', 48));
        $foreign = app(ScenarioService::class)->create($this->vote, 'Von jemand anderem', $theirs);
        $promoted = app(ScenarioService::class)->create($this->vote, 'Jetzt Hauptszenario', Guest::query()->whereKeyNot($theirs->id)->sole());
        app(ScenarioService::class)->setMain($promoted, $this->editor);
        test()->withCookie(GuestSession::COOKIE, BROWSER);

        foreach ([$this->scenario, $this->other, $foreign, $promoted] as $scenario) {
            $this->patch(route('guest.scenarios.update', [$this->affair, $this->vote, $scenario]), ['name' => 'X'])->assertForbidden();
            $this->delete(route('guest.scenarios.destroy', [$this->affair, $this->vote, $scenario]))->assertForbidden();
        }
    });

    it('lets viewer guests look and compare, not create or change', function () {
        $this->link->forceFill(['role' => WorkspaceRole::Viewer])->save();
        asGuest();

        $this->get(route('guest.scenarios.show', [$this->affair, $this->vote, $this->other]))->assertOk();
        $this->get(route('guest.scenarios.index', [$this->affair, $this->vote]))->assertOk()->assertInertia(fn ($page) => $page->where('canCreate', false));
        $this->post(route('guest.scenarios.store', [$this->affair, $this->vote]), ['name' => 'X'])->assertForbidden();
        guestAssess('yes', $this->other)->assertForbidden();
    });

    it('does not branch from or compare with another vote', function () {
        $foreign = app(ScenarioRoster::class)->mainScenario(Vote::factory()->for_(Affair::factory()->create(['workspace_id' => $this->workspace->id]))->create());
        asGuest();

        $this->post(route('guest.scenarios.store', [$this->affair, $this->vote]), ['name' => 'X', 'branch_from' => $foreign->id])->assertSessionHasErrors('branch_from');
        $this->get(route('guest.scenarios.index', [$this->affair, $this->vote, 'compare' => [$this->scenario->id, $foreign->id]]))->assertInertia(fn ($page) => $page->where('compare', [$this->scenario->id]));
    });

    it('moves a guest\'s scenarios to their account when claimed', function () {
        $guest = asGuest();
        $own = app(ScenarioService::class)->create($this->vote, 'Ginas Variante', $guest);

        app(GuestService::class)->claim($this->editor, BROWSER);

        expect($own->refresh()->created_by)->toBe($this->editor->id)->and($own->created_by_guest_id)->toBeNull();
    });
});

describe('what a guest never sees', function () {
    it('hides general notes about members', function () {
        commentBy($this->editor, ['affair_id' => null, 'commentable_type' => 'person', 'commentable_id' => (string) $this->person->id, 'body_html' => '<p>GEHEIM</p>']);
        asGuest();

        foreach ([route('guest.affair', $this->affair), route('guest.votes.show', [$this->affair, $this->vote])] as $url) {
            expect($this->get($url)->assertOk()->getContent())->not->toContain('GEHEIM');
        }
    });

    it('answers 404 on every guest route of another affair', function () {
        $foreign = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
        $vote = Vote::factory()->for_($foreign)->create();
        $scenario = app(ScenarioRoster::class)->mainScenario($vote);
        $comment = commentBy($this->editor, ['affair_id' => $foreign->id, 'commentable_type' => 'affair', 'commentable_id' => $foreign->id]);
        $document = new AffairDocument(['kind' => 'other', 'title' => 'Link', 'url' => 'https://example.ch']);
        $document->workspace_id = $this->workspace->id;
        $document->affair_id = $foreign->id;
        $document->save();
        $official = OfficialVote::query()->create(['council' => 'NR', 'source' => 'odata', 'source_id' => '1', 'voted_at' => '2026-06-01 10:00', 'yes_count' => 2, 'no_count' => 1]);
        $result = new Result(['title' => 'Eintreten', 'majority_rule' => 'simple']);
        $result->forceFill(['workspace_id' => $this->workspace->id, 'affair_id' => $foreign->id, 'official_vote_id' => $official->id])->save();
        asGuest();

        $children = ['vote' => $vote->id, 'scenario' => $scenario->id, 'comment' => $comment->id, 'document' => $document->id, 'person' => $this->person->id, 'result' => $result->id];
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('guest-of-affair', $r->gatherMiddleware(), true));
        // 21 with the PDF of a text document (D-108).
        expect($routes)->toHaveCount(21);

        foreach ($routes as $route) {
            $method = strtolower(collect($route->methods())->first());
            $params = collect($route->parameterNames())->reject(fn ($n) => $n === 'affair')->mapWithKeys(fn ($n) => [$n => $children[$n]])->all();

            // The other affair, and its children under the guest's own affair.
            $this->{$method}(route($route->getName(), ['affair' => $foreign->id, ...$params]))->assertNotFound();
            if (array_diff(array_keys($params), ['person']) !== []) {
                $this->{$method}(route($route->getName(), ['affair' => $this->affair->id, ...$params]))->assertNotFound();
            }
        }
    });

    it('reaches no page for members', function () {
        asGuest();
        $children = ['workspace' => $this->workspace->slug, 'affair' => $this->affair->id, 'vote' => $this->vote->id, 'scenario' => $this->scenario->id, 'person' => $this->person->id, 'inviteLink' => $this->link->id, 'guest' => Guest::query()->sole()->id];
        $checked = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('workspace', $route->gatherMiddleware(), true)) {
                continue;
            }
            $method = strtolower(collect($route->methods())->first());
            $params = collect($route->parameterNames())->mapWithKeys(fn ($n) => [$n => $children[$n] ?? '00000000-0000-7000-8000-000000000000'])->all();
            $response = $this->{$method}(route($route->getName(), $params));
            // Not signed in: the login page (or 404 for a made-up child).
            expect($response->status())->toBeIn([302, 404]);
            if ($response->status() === 302) {
                $response->assertRedirect(route('login'));
            }
            $checked++;
        }

        expect($checked)->toBeGreaterThan(50);
        $this->get(route('portraits.show', $this->person))->assertRedirect(route('login'));
    });

    it('lets nobody in without the cookie, or with someone else\'s', function () {
        Guest::factory()->through($this->link)->withSession(BROWSER)->create();

        $this->get(route('guest.affair', $this->affair))->assertNotFound();
        $this->withCookie(GuestSession::COOKIE, str_repeat('x', 48))->get(route('guest.affair', $this->affair))->assertNotFound();
        $this->withUnencryptedCookie(GuestSession::COOKIE, BROWSER)->get(route('guest.affair', $this->affair))->assertNotFound();
    });
});

describe('ending access', function () {
    it('ends access for everyone who joined through a revoked link', function () {
        Event::fake([GuestAccessEnded::class]);
        $guest = asGuest();
        guestComment();

        $this->actingAs($this->editor, 'web')->delete(route('workspaces.affairs.invite-links.destroy', [$this->workspace, $this->affair, $this->link]))->assertRedirect();
        Auth::guard('web')->logout();

        $this->get(route('guest.affair', $this->affair))->assertNotFound()->assertInertia(fn ($page) => $page->component('guests/Ended')->missing('affair'));
        guestAssess()->assertNotFound();
        guestComment()->assertNotFound();
        joinAs('Wieder da')->assertSessionHasErrors('name');
        expect(Comment::query()->count())->toBe(1);
        Event::assertDispatched(GuestAccessEnded::class, fn ($e) => $e->broadcastOn()->name === "private-guest.{$guest->id}");
    });

    it('bans one guest at once, also against joining again, and unbans', function () {
        $guest = asGuest();
        $other = Guest::factory()->through($this->link)->withSession(str_repeat('o', 48))->create();
        $this->get(route('guest.affair', $this->affair))->assertOk();

        $this->actingAs($this->editor, 'web')->post(route('workspaces.affairs.guests.ban', [$this->workspace, $this->affair, $guest]))->assertRedirect();
        Auth::guard('web')->logout();

        $this->get(route('guest.affair', $this->affair))->assertNotFound();
        joinAs('Andere Person')->assertSessionHasErrors('name');
        $this->withCookie(GuestSession::COOKIE, str_repeat('o', 48))->get(route('guest.affair', $this->affair))->assertOk();

        $this->actingAs($this->editor, 'web')->post(route('workspaces.affairs.guests.unban', [$this->workspace, $this->affair, $guest]));
        Auth::guard('web')->logout();
        $this->withCookie(GuestSession::COOKIE, BROWSER)->get(route('guest.affair', $this->affair))->assertOk();
        expect(Activity::query()->whereIn('event', ['guest.banned', 'guest.unbanned'])->count())->toBe(2);
    });
});

describe('managing links', function () {
    it('creates a link, shows it once and stores only the hash', function () {
        $response = $this->actingAs($this->editor, 'web')->post(route('workspaces.affairs.invite-links.store', [$this->workspace, $this->affair]), [
            'label' => 'Vier Pfoten', 'role' => 'viewer', 'max_uses' => 5, 'expires_on' => today()->addWeek()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $link = InviteLink::query()->where('label', 'Vier Pfoten')->sole();
        $url = session('inertia.flash_data.inviteUrl') ?? data_get(session()->all(), 'inertia.flash_data.inviteUrl');
        expect($url)->toBeString();
        $token = basename((string) $url);
        expect($link->token_hash)->toBe(InviteLink::hashToken($token))
            ->and($link->expires_at->isSameDay(today()->addWeek()))->toBeTrue()
            ->and(json_encode(Activity::all()))->not->toContain($token);
    });

    it('does not create links with the owner role', function () {
        $this->actingAs($this->editor, 'web')->post(route('workspaces.affairs.invite-links.store', [$this->workspace, $this->affair]), ['label' => 'x', 'role' => 'owner'])
            ->assertSessionHasErrors('role');
    });

    it('is closed to viewers', function () {
        $viewer = memberOf($this->workspace, WorkspaceRole::Viewer);
        $guest = Guest::factory()->through($this->link)->create();

        $this->actingAs($viewer);
        $this->post(route('workspaces.affairs.invite-links.store', [$this->workspace, $this->affair]), ['label' => 'x', 'role' => 'viewer'])->assertForbidden();
        $this->delete(route('workspaces.affairs.invite-links.destroy', [$this->workspace, $this->affair, $this->link]))->assertForbidden();
        $this->post(route('workspaces.affairs.guests.ban', [$this->workspace, $this->affair, $guest]))->assertForbidden();
        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))->assertInertia(fn ($page) => $page->where('inviteLinks', []));
    });

    it('lists the guests per link for editors', function () {
        Guest::factory()->through($this->link)->create();

        $this->actingAs($this->editor, 'web')->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))
            ->assertInertia(fn ($page) => $page->where('inviteLinks.0.guests.0.name', 'Gina Gast')->where('inviteLinks.0.status', 'open')->missing('inviteLinks.0.token_hash'));
    });
});

describe('claiming', function () {
    it('moves the guest\'s work to the member who signs in', function () {
        $guest = asGuest();
        guestAssess();
        guestComment();
        $member = memberOf($this->workspace, WorkspaceRole::Viewer);

        $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($member, 'web');

        $key = (string) $member->id;
        expect(AssessmentEvent::query()->sole()->only('actor_type', 'actor_id'))->toBe(['actor_type' => 'user', 'actor_id' => $key])
            ->and(Assessment::query()->sole()->only('updated_by_type', 'updated_by_id'))->toBe(['updated_by_type' => 'user', 'updated_by_id' => $key])
            ->and(Comment::query()->sole()->only('author_type', 'author_id'))->toBe(['author_type' => 'user', 'author_id' => $key])
            ->and($guest->refresh()->claimed_by)->toBe($member->id)
            ->and(Activity::query()->where('event', 'guest.claimed')->count())->toBe(1);
        // The guest is gone; members use the normal page.
        $this->get(route('guest.affair', $this->affair))->assertRedirect(route('workspaces.affairs.show', [$this->workspace, $this->affair]));
    });

    it('changes nothing for users outside the workspace, who stay guests', function () {
        $guest = asGuest();
        guestComment();
        $outsider = User::factory()->create();

        expect(app(GuestService::class)->claim($outsider, BROWSER))->toBe(0);
        $this->actingAs($outsider)->get(route('guest.affair', $this->affair))->assertOk();
        expect($guest->refresh()->claimed_at)->toBeNull()->and(Comment::query()->sole()->author_type)->toBe('guest');
    });

    it('does not claim banned or revoked guests, or other guests\' work', function () {
        $member = memberOf($this->workspace, WorkspaceRole::Viewer);
        $banned = asGuest();
        $banned->forceFill(['banned_at' => now()])->save();
        Guest::factory()->through($this->link)->create();

        expect(app(GuestService::class)->claim($member, BROWSER))->toBe(0);

        $banned->forceFill(['banned_at' => null])->save();
        $this->link->forceFill(['revoked_at' => now()])->save();
        expect(app(GuestService::class)->claim($member, BROWSER))->toBe(0);
    });
});

describe('live updates', function () {
    function guestChannel(string $channel): TestResponse
    {
        return test()->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
    }

    beforeEach(function () {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
        app()->forgetInstance(BroadcastManager::class);
        Broadcast::clearResolvedInstances();
        require base_path('routes/channels.php');
    });

    it('lets guests into their own channel and the presence of their affair\'s scenarios only', function () {
        $guest = asGuest();
        $stranger = Guest::factory()->through($this->link)->create();
        $foreign = app(ScenarioRoster::class)->mainScenario(Vote::factory()->for_(Affair::factory()->create(['workspace_id' => $this->workspace->id]))->create());

        guestChannel("private-guest.{$guest->id}")->assertOk();
        expect(guestChannel("presence-scenario-presence.{$this->scenario->id}")->assertOk()->getContent())->toContain('Gina Gast (Gast)');
        guestChannel("private-guest.{$stranger->id}")->assertForbidden();
        guestChannel("private-scenario.{$this->scenario->id}")->assertForbidden();
        guestChannel("presence-scenario-presence.{$foreign->id}")->assertForbidden();
        guestChannel("private-scenario.{$foreign->id}")->assertForbidden();

        $guest->forceFill(['banned_at' => now()])->save();
        guestChannel("private-guest.{$guest->id}")->assertForbidden();
        guestChannel("presence-scenario-presence.{$this->scenario->id}")->assertForbidden();
    });

    it('works for a guest who is signed in, but not a member', function () {
        $guest = asGuest();
        $this->actingAs(User::factory()->create());

        guestChannel("private-guest.{$guest->id}")->assertOk();
        guestChannel("presence-scenario-presence.{$this->scenario->id}")->assertOk();
        guestChannel("private-scenario.{$this->scenario->id}")->assertForbidden();
    });
});

it('sends changes in every scenario to active guests of the affair', function () {
    Event::fake([AssessmentsChanged::class]);
    $guest = asGuest();
    Guest::factory()->through($this->link)->create(['banned_at' => now()]);
    Guest::factory()->through(InviteLink::factory()->forAffair(Affair::factory()->create(['workspace_id' => $this->workspace->id]))->create())->create();
    $service = app(AssessmentService::class);

    $service->apply($this->scenario, [new AssessmentChange($this->person->id, Stance::Yes)], $this->editor);
    Event::assertDispatched(AssessmentsChanged::class, fn ($e) => collect($e->broadcastOn())->pluck('name')->all() === ["private-scenario.{$this->scenario->id}", "private-guest.{$guest->id}"]);

    DB::table('scenarios')->where('id', $this->scenario->id)->update(['is_main' => false]);
    Event::fake([AssessmentsChanged::class]);
    $service->apply($this->scenario->refresh(), [new AssessmentChange($this->person->id, Stance::No)], $this->editor);
    Event::assertDispatched(AssessmentsChanged::class, fn ($e) => collect($e->broadcastOn())->pluck('name')->all() === ["private-scenario.{$this->scenario->id}", "private-guest.{$guest->id}"]);
});

// The suite runs with the «array» driver; the app stores sessions in the database.
describe('database sessions', function () {
    beforeEach(fn () => config(['session.driver' => 'database']));

    it('stores no user for a guest', function () {
        asGuest();

        $this->get(route('guest.affair', $this->affair))->assertOk();
        guestAssess()->assertOk();

        expect(DB::table('sessions')->count())->toBeGreaterThan(0)
            ->and(DB::table('sessions')->whereNotNull('user_id')->count())->toBe(0);
    });

    it('keeps the user of someone who is signed in and also a guest', function () {
        asGuest();
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->get(route('guest.affair', $this->affair))->assertOk();

        expect(DB::table('sessions')->pluck('user_id')->all())->toBe([$user->id]);
    });

    it('stores the user for members as before', function () {
        $this->actingAs($this->editor, 'web')->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))->assertOk();

        expect(DB::table('sessions')->pluck('user_id')->all())->toBe([$this->editor->id]);
    });
});
