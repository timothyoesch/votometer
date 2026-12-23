<?php

use App\Enums\Council;
use App\Enums\Stance;
use App\Enums\WorkspaceRole;
use App\Events\AssessmentsChanged;
use App\Guests\GuestSession;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Notifications\MentionedInComment;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\PersonHints;
use App\Tally\ScenarioRoster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Kommission content (D-090 rules, D-103): only members of a Kreis with the
 * Kommission, with the current Kommissions-Vereinbarung and two-factor login,
 * see it, and even they never outside the Entscheid itself.
 *
 * Every secret in this world contains «GEHEIM»; responses for those who may
 * not see it must not contain the word at all.
 */

beforeEach(function () {
    $this->workspace = Workspace::factory()->create(['committee_work' => true]);
    $this->spk = kommission('SPK-N', Council::NR);
    $this->insider = cvUser($this->workspace, WorkspaceRole::Editor);
    $this->circle = circleIn($this->workspace, 'Staatspolitik', [$this->spk], [$this->insider]);

    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id, 'title' => 'Pelzimport']);
    $this->council = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt', 'title' => 'Gesamtabstimmung NR']);
    $this->secret = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt', 'title' => 'GEHEIM-ENTSCHEID']);
    $this->secret->forceFill(['committee_id' => $this->spk->id])->save();

    $this->person = CouncilMembership::factory()->create(['council' => Council::NR])->person_id;
    // In the Kommission, so they are on the Entscheid's roster (D-106).
    CommitteeMembership::query()->create([
        'parl_id' => (string) Str::uuid(), 'person_id' => $this->person, 'committee_id' => $this->spk->id,
        'function_code' => 1, 'start_date' => '2023-12-04',
    ]);
    $this->scenario = app(ScenarioRoster::class)->mainScenario($this->secret, $this->insider);
    $this->scenario->update(['name' => 'GEHEIM-SZENARIO']);
    app(AssessmentService::class)->apply($this->scenario, [
        new AssessmentChange($this->person, Stance::Yes, 'high', 'direct_contact', 'GEHEIM-NOTIZ'),
    ], $this->insider);

    // About a member from the Entscheid's member dialog, and on the Entscheid.
    $this->comment = cvComment($this->insider, 'person', (string) $this->person, 'GEHEIM-KOMMENTAR', $this->secret->id);
    cvComment($this->insider, 'vote', $this->secret->id, 'GEHEIM-ZUM-ENTSCHEID', $this->secret->id);
    cvComment($this->insider, 'affair', $this->affair->id, 'OFFEN-KOMMENTAR');
});

/**
 * A workspace member with what Kommission access needs, unless told otherwise.
 */
function cvUser(Workspace $workspace, WorkspaceRole $role, bool $twoFactor = true, bool $agreement = true): User
{
    $factory = User::factory();
    $factory = $twoFactor ? $factory->withTwoFactor() : $factory;
    $factory = $agreement ? $factory->withCommitteeAgreement() : $factory;
    $user = $factory->create();
    $workspace->addMember($user, $role);

    return $user;
}

function cvComment(User $author, string $type, string $id, string $text, ?string $context = null): Comment
{
    $comment = new Comment([
        'affair_id' => test()->affair->id, 'commentable_type' => $type, 'commentable_id' => $id, 'kind' => 'note',
        'body_json' => ['type' => 'doc'], 'body_html' => "<p>{$text}</p>", 'body_text' => $text,
        'context_vote_id' => $context,
    ]);
    $comment->workspace_id = test()->workspace->id;
    $comment->setActor('author', $author);
    $comment->save();

    return $comment;
}

/**
 * Those who must not see the Kommissions-Entscheid. A guest is tested on the
 * guest routes.
 */
function cvOutsider(string $kind): User
{
    $workspace = test()->workspace;

    return match ($kind) {
        'member not in a Kreis' => cvUser($workspace, WorkspaceRole::Editor),
        'owner not in a Kreis' => cvUser($workspace, WorkspaceRole::Owner),
        'Kreis member without agreement' => tap(cvUser($workspace, WorkspaceRole::Editor, agreement: false), fn (User $u) => test()->circle->members()->attach($u->id)),
        'Kreis member without 2FA' => tap(cvUser($workspace, WorkspaceRole::Editor, twoFactor: false), fn (User $u) => test()->circle->members()->attach($u->id)),
        'Kreis member, Kommissionsarbeit off' => tap(test()->insider, fn () => $workspace->update(['committee_work' => false])),
        'other workspace' => cvUser(Workspace::factory()->create(['committee_work' => true]), WorkspaceRole::Owner),
    };
}

dataset('outsiders', [
    'member not in a Kreis',
    'owner not in a Kreis',
    'Kreis member without agreement',
    'Kreis member without 2FA',
    'Kreis member, Kommissionsarbeit off',
    'other workspace',
]);

/*
 * Every workspace route about an Entscheid, its scenarios or a comment.
 * Datasets are built before the app boots; the first test fails when a
 * route is missing here.
 */
const COMMITTEE_ROUTES = [
    'workspaces.affairs.votes.show',
    'workspaces.affairs.votes.print',
    'workspaces.affairs.votes.print.pdf',
    'workspaces.affairs.votes.edit',
    'workspaces.affairs.votes.update',
    'workspaces.affairs.votes.destroy',
    'workspaces.affairs.votes.move',
    'workspaces.affairs.votes.result.update',
    'workspaces.affairs.votes.result.destroy',
    'workspaces.affairs.votes.substitutions.store',
    'workspaces.affairs.votes.substitutions.destroy',
    'workspaces.affairs.votes.presiding.update',
    'workspaces.affairs.votes.committee-result.update',
    'workspaces.affairs.votes.committee-result.destroy',
    'workspaces.affairs.votes.scenarios.index',
    'workspaces.affairs.votes.scenarios.create',
    'workspaces.affairs.votes.scenarios.sources',
    'workspaces.affairs.votes.scenarios.store',
    'workspaces.affairs.votes.scenarios.show',
    'workspaces.affairs.votes.scenarios.update',
    'workspaces.affairs.votes.scenarios.destroy',
    'workspaces.affairs.votes.scenarios.main',
    'workspaces.affairs.votes.scenarios.lock',
    'workspaces.affairs.votes.scenarios.unlock',
    'workspaces.affairs.votes.scenarios.verify',
    'workspaces.affairs.votes.scenarios.history',
    'workspaces.affairs.votes.scenarios.assessments.update',
    'workspaces.affairs.votes.scenarios.assessments.undo',
    'workspaces.comments.update',
    'workspaces.comments.destroy',
];

const COMMITTEE_GUEST_ROUTES = [
    'guest.votes.show',
    'guest.scenarios.index',
    'guest.scenarios.create',
    'guest.scenarios.sources',
    'guest.scenarios.store',
    'guest.scenarios.show',
    'guest.scenarios.update',
    'guest.scenarios.destroy',
    'guest.assessments.update',
    'guest.assessments.undo',
    'guest.history',
    'guest.comments.update',
    'guest.comments.destroy',
];

/**
 * Calls the route with the Kommissions-Entscheid, its scenario and comment.
 */
function cvRouteCall(string $name): TestResponse
{
    /** @var Route $route */
    $route = RouteFacade::getRoutes()->getByName($name);
    $children = ['affair' => test()->affair->id, 'vote' => test()->secret->id, 'scenario' => test()->scenario->id, 'comment' => test()->comment->id];
    $parameters = str_starts_with($name, 'guest.') ? [] : ['workspace' => test()->workspace->slug];

    foreach ($route->parameterNames() as $parameter) {
        if ($parameter === 'workspace') {
            continue;
        }
        if (! array_key_exists($parameter, $children)) {
            throw new LogicException("Add a child for {{$parameter}} of route {$name}.");
        }
        $parameters[$parameter] = $children[$parameter];
    }

    $method = strtolower(collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first());

    return test()->{$method}(route($name, $parameters), []);
}

function cvExpectHidden(TestResponse $response): void
{
    expect($response->status())->toBeIn([403, 404])
        ->and($response->getContent())->not->toContain('GEHEIM');
}

function cvGuest(): void
{
    $browser = str_repeat('g', 48);
    Guest::factory()->through(InviteLink::factory()->forAffair(test()->affair)->create())->withSession($browser)->create();
    test()->withCookie(GuestSession::COOKIE, $browser);
}

/**
 * Pages and lists that never show Kommission content (rule 2), with their
 * response.
 *
 * @return array<string, TestResponse>
 */
function cvListings(User $user): array
{
    $ws = test()->workspace;
    test()->actingAs($user);

    return [
        'dashboard' => test()->get(route('workspaces.show', $ws)),
        'Geschäfte' => test()->get(route('workspaces.affairs.index', $ws)),
        'Ratsmitglieder' => test()->get(route('workspaces.people.index', $ws)),
        'person page' => test()->get(route('workspaces.people.show', [$ws, test()->person])),
        'council vote page' => test()->get(route('workspaces.affairs.votes.show', [$ws, test()->affair, test()->council])),
        'scenario sources' => test()->getJson(route('workspaces.affairs.votes.scenarios.sources', [$ws, test()->affair, test()->council, 'q' => 'GEHEIM'])),
        'affair options' => test()->getJson(route('workspaces.affairs.options', [$ws, 'q' => 'Pelz'])),
    ];
}

it('lists every route about an Entscheid, a scenario or a comment', function () {
    $names = collect(RouteFacade::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => array_intersect(['vote', 'scenario', 'comment'], $route->parameterNames()) !== [])
        ->map(fn (Route $route) => $route->getName())
        ->sort()->values()->all();

    expect($names)->toEqualCanonicalizing([...COMMITTEE_ROUTES, ...COMMITTEE_GUEST_ROUTES]);
});

describe('who may not see it', function () {
    it('finds no route of the Kommissions-Entscheid', function (string $route, string $outsider) {
        $this->actingAs(cvOutsider($outsider));

        cvExpectHidden(cvRouteCall($route));
    })->with(COMMITTEE_ROUTES)->with('outsiders');

    it('finds nothing of it in any listing', function (string $outsider) {
        foreach (cvListings(cvOutsider($outsider)) as $page => $response) {
            expect($response->status())->toBeLessThan(500, $page)
                ->and($response->getContent())->not->toContain('GEHEIM', $page);
        }
        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))
            ->assertDontSee('GEHEIM');
    })->with('outsiders');

    it('as a guest, finds no route of it', function (string $route) {
        cvGuest();

        cvExpectHidden(cvRouteCall($route));
    })->with(COMMITTEE_GUEST_ROUTES);

    it('as a guest, finds nothing of it in the affair', function () {
        cvGuest();

        $this->get(route('guest.affair', $this->affair))->assertOk()->assertDontSee('GEHEIM')->assertSee('OFFEN-KOMMENTAR');
        $this->get(route('guest.votes.show', [$this->affair, $this->council]))->assertOk()->assertDontSee('GEHEIM');
        $this->withCredentials()->getJson(route('guest.scenarios.sources', [$this->affair, $this->council, 'q' => 'GEHEIM']))->assertOk()->assertDontSee('GEHEIM');
    });

    it('cannot listen to its scenario', function (string $outsider) {
        cvChannels();

        $this->actingAs(cvOutsider($outsider))
            ->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-scenario.{$this->scenario->id}"])
            ->assertForbidden();
        $this->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "presence-scenario-presence.{$this->scenario->id}"])
            ->assertForbidden();
    })->with('outsiders');

    it('cannot let a Haltung of a contact log go to it', function () {
        $outsider = cvOutsider('member not in a Kreis');

        $this->actingAs($outsider)->post(route('workspaces.affairs.comments.store', [$this->workspace, $this->affair]), [
            'subject_type' => 'person', 'subject_id' => (string) $this->person, 'kind' => 'contact_log',
            'body' => cvDoc('Gespräch'), 'contact_date' => today()->toDateString(), 'contact_channel' => 'conversation',
            'resulting_stance' => 'no', 'resulting_vote_id' => $this->secret->id,
        ])->assertSessionHasErrors('resulting_vote_id');

        $this->post(route('workspaces.affairs.comments.store', [$this->workspace, $this->affair]), [
            'subject_type' => 'person', 'subject_id' => (string) $this->person, 'kind' => 'note',
            'body' => cvDoc('Notiz'), 'context_vote_id' => $this->secret->id,
        ])->assertSessionHasErrors('context_vote_id');
    });
});

describe('Kreis members with access', function () {
    it('reach the Entscheid, with the lock and the Kreis', function () {
        $this->actingAs($this->insider)
            ->get(route('workspaces.affairs.votes.show', [$this->workspace, $this->affair, $this->secret]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('vote.committee.abbreviation', 'SPK-N')
                ->where('vote.committee.circles', ['Staatspolitik'])
                ->where('comments', fn ($comments) => collect($comments)->pluck('html')->sort()->values()->all() === ['<p>GEHEIM-KOMMENTAR</p>', '<p>GEHEIM-ZUM-ENTSCHEID</p>']));

        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))
            ->assertOk()
            ->assertSee('GEHEIM-ENTSCHEID')
            // The Diskussion is outside every Kommission.
            ->assertDontSee('GEHEIM-KOMMENTAR')
            ->assertDontSee('GEHEIM-ZUM-ENTSCHEID')
            ->assertSee('OFFEN-KOMMENTAR');
    });

    it('never see it outside the Entscheid (rule 2)', function () {
        foreach (cvListings($this->insider) as $page => $response) {
            expect($response->status())->toBeLessThan(500, $page)
                ->and($response->getContent())
                ->not->toContain('GEHEIM-KOMMENTAR', $page)
                ->not->toContain('GEHEIM-ZUM-ENTSCHEID', $page)
                ->not->toContain('GEHEIM-NOTIZ', $page)
                ->not->toContain('GEHEIM-SZENARIO', $page);
        }

        expect(app(PersonHints::class)->for(Person::query()->findOrFail($this->person), $this->workspace->id))->toBe([]);
    });

    it('may listen to its scenario', function () {
        cvChannels();

        $this->actingAs($this->insider)
            ->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-scenario.{$this->scenario->id}"])
            ->assertOk();
    });

    it('cannot link an official result to it', function () {
        expect($this->insider->can('linkResult', $this->secret))->toBeFalse();
    });

    it('keep comments from the Entscheid in its context', function () {
        $this->actingAs($this->insider);
        $store = fn (array $data) => $this->post(route('workspaces.affairs.comments.store', [$this->workspace, $this->affair]), [
            'kind' => 'note', 'body' => cvDoc('Neu'), ...$data,
        ]);

        // From the member dialog of the Entscheid.
        $store(['subject_type' => 'person', 'subject_id' => (string) $this->person, 'context_vote_id' => $this->secret->id])->assertSessionHasNoErrors();
        expect(Comment::query()->latest('created_at')->first()->context_vote_id)->toBe($this->secret->id);

        // A reply inherits the context of its thread, whatever is sent.
        $store(['subject_type' => 'person', 'subject_id' => (string) $this->person, 'parent_id' => $this->comment->id])->assertSessionHasNoErrors();
        expect(Comment::query()->where('parent_id', $this->comment->id)->sole()->context_vote_id)->toBe($this->secret->id);

        // On a scenario: its Entscheid.
        $store(['subject_type' => 'scenario', 'subject_id' => $this->scenario->id])->assertSessionHasNoErrors();
        expect(Comment::query()->where('commentable_type', 'scenario')->sole()->context_vote_id)->toBe($this->secret->id);

        // A Haltung from the Entscheid goes only to the Entscheid.
        $store([
            'subject_type' => 'person', 'subject_id' => (string) $this->person, 'kind' => 'contact_log',
            'contact_date' => today()->toDateString(), 'contact_channel' => 'conversation',
            'resulting_stance' => 'no', 'resulting_vote_id' => $this->council->id, 'context_vote_id' => $this->secret->id,
        ])->assertSessionHasErrors('resulting_vote_id');

        // From the Diskussion: no Haltung for the Kommissions-Entscheid.
        $store([
            'subject_type' => 'person', 'subject_id' => (string) $this->person, 'kind' => 'contact_log',
            'contact_date' => today()->toDateString(), 'contact_channel' => 'conversation',
            'resulting_stance' => 'no', 'resulting_vote_id' => $this->secret->id,
        ])->assertSessionHasErrors('resulting_vote_id');
    });
});

describe('audit and mails', function () {
    it('keeps only IDs in the audit log of Kommission content', function () {
        $this->actingAs($this->insider)
            ->delete(route('workspaces.affairs.votes.scenarios.destroy', [$this->workspace, $this->affair, $this->secret, cvSecondScenario()]))
            ->assertRedirect();
        $this->delete(route('workspaces.affairs.votes.destroy', [$this->workspace, $this->affair, $this->secret]))->assertRedirect();

        $logged = Activity::query()->whereIn('description', ['scenario.deleted', 'vote.deleted'])->get();
        expect($logged)->toHaveCount(2)
            ->and($logged->toJson())->not->toContain('GEHEIM');
    });

    it('sends only a link in mention mails from Kommission content', function () {
        Notification::fake();
        $colleague = $this->insider;
        $author = cvUser($this->workspace, WorkspaceRole::Editor);
        $this->circle->members()->attach($author->id);

        $this->actingAs($author)->post(route('workspaces.affairs.comments.store', [$this->workspace, $this->affair]), [
            'subject_type' => 'vote', 'subject_id' => $this->secret->id, 'kind' => 'note',
            'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
                ['type' => 'mention', 'attrs' => ['id' => $colleague->id, 'label' => $colleague->name]],
                ['type' => 'text', 'text' => ' GEHEIM-ERWAEHNUNG'],
            ]]]],
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($colleague, MentionedInComment::class, function ($notification) use ($colleague) {
            $mail = $notification->toMail($colleague);

            return ! str_contains(json_encode($mail->toArray()), 'GEHEIM');
        });
    });
});

it('backfills the context of comments on Entscheide and scenarios', function () {
    $migration = require database_path('migrations/2026_12_28_100001_add_context_vote_to_comments.php');
    $migration->down();
    $migration->up();

    expect(Comment::query()->withoutGlobalScopes()->where('commentable_type', 'vote')->sole()->context_vote_id)->toBe($this->secret->id)
        ->and(Comment::query()->withoutGlobalScopes()->where('commentable_type', 'affair')->sole()->context_vote_id)->toBeNull();
});

it('adds no guest channels for Kommission scenarios', function () {
    Event::fake([AssessmentsChanged::class]);
    Guest::factory()->through(InviteLink::factory()->forAffair($this->affair)->create())->create(['last_seen_at' => now()]);

    app(AssessmentService::class)->apply($this->scenario->fresh(), [new AssessmentChange($this->person, Stance::No)], $this->insider);

    Event::assertDispatched(AssessmentsChanged::class, fn ($event) => count($event->broadcastOn()) === 1);
});

function cvDoc(string $text): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

function cvSecondScenario(): Scenario
{
    $scenario = new Scenario(['name' => 'GEHEIM-VARIANTE', 'is_main' => false]);
    $scenario->workspace_id = test()->workspace->id;
    $scenario->vote_id = test()->secret->id;
    $scenario->save();

    return $scenario;
}

function cvChannels(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test',
    ]);
    app(BroadcastManager::class)->forgetDrivers();
    require base_path('routes/channels.php');
}
