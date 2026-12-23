<?php

use App\Documents\TextDocuments;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\AffairDocumentVersion;
use App\Models\Circle;
use App\Models\Comment;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Label;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\Task;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Models\WorkspaceExport;
use App\Models\WorkspaceInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * Every route inside a workspace (middleware "workspace"). New routes are
 * picked up automatically, so they can't skip the isolation check.
 *
 * @return list<Route>
 */
function workspaceRoutes(): array
{
    return collect(RouteFacade::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => in_array('workspace', $route->gatherMiddleware(), true))
        ->values()
        ->all();
}

/**
 * Fills the route parameters. Child parameters come from $children, so a test
 * can point them at another workspace.
 *
 * @param  array<string, mixed>  $children
 */
function workspaceUrl(Route $route, Workspace $workspace, array $children): string
{
    $parameters = ['workspace' => $workspace->slug];

    foreach ($route->parameterNames() as $name) {
        if ($name === 'workspace') {
            continue;
        }

        if (! array_key_exists($name, $children)) {
            throw new LogicException("Isolation test: add a child model for parameter {{$name}} of route {$route->getName()}.");
        }

        $parameters[$name] = $children[$name];
    }

    return route($route->getName(), $parameters);
}

function callRoute(Route $route, string $url): TestResponse
{
    $method = strtolower(collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first());

    return test()->{$method}($url, []);
}

/*
 * Every route inside a workspace. Datasets are built before the app boots, so
 * the list is explicit; the first test fails when a route is missing here.
 */
const WORKSPACE_ROUTES = [
    'workspaces.show',
    'workspaces.edit',
    'workspaces.update',
    'workspaces.members.index',
    'workspaces.members.update',
    'workspaces.members.destroy',
    'workspaces.invitations.store',
    'workspaces.invitations.destroy',
    'workspaces.invitations.link',
    'workspaces.affairs.index',
    'workspaces.results.index',
    'workspaces.results.create',
    'workspaces.results.lookup',
    'workspaces.results.store',
    'workspaces.affairs.create',
    'workspaces.affairs.options',
    'workspaces.affairs.store',
    'workspaces.affairs.import',
    'workspaces.affairs.show',
    'workspaces.affairs.edit',
    'workspaces.affairs.update',
    'workspaces.affairs.destroy',
    'workspaces.affairs.resync',
    'workspaces.affairs.votes.create',
    'workspaces.affairs.votes.show',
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
    'workspaces.affairs.results.create',
    'workspaces.affairs.results.candidates',
    'workspaces.affairs.results.lookup',
    'workspaces.affairs.results.show',
    'workspaces.affairs.results.store',
    'workspaces.affairs.results.update',
    'workspaces.affairs.results.destroy',
    'workspaces.affairs.votes.result.update',
    'workspaces.affairs.votes.result.destroy',
    'workspaces.affairs.votes.substitutions.store',
    'workspaces.affairs.votes.substitutions.destroy',
    'workspaces.affairs.votes.presiding.update',
    'workspaces.affairs.votes.committee-result.update',
    'workspaces.affairs.votes.committee-result.destroy',
    'workspaces.affairs.votes.store',
    'workspaces.affairs.votes.edit',
    'workspaces.affairs.votes.update',
    'workspaces.affairs.votes.destroy',
    'workspaces.affairs.votes.move',
    'workspaces.affairs.documents.store',
    'workspaces.affairs.documents.show',
    'workspaces.affairs.documents.destroy',
    'workspaces.affairs.documents.update',
    'workspaces.affairs.documents.restore',
    'workspaces.affairs.documents.briefing',
    'workspaces.affairs.documents.markdown',
    'workspaces.affairs.documents.pdf',
    'workspaces.affairs.votes.print',
    'workspaces.affairs.votes.print.pdf',
    'workspaces.affairs.invite-links.store',
    'workspaces.affairs.invite-links.destroy',
    'workspaces.affairs.guests.ban',
    'workspaces.affairs.guests.unban',
    'workspaces.affairs.comments.store',
    'workspaces.comments.update',
    'workspaces.comments.destroy',
    'workspaces.affairs.owners.update',
    'workspaces.affairs.labels.update',
    'workspaces.affairs.follow.store',
    'workspaces.affairs.follow.destroy',
    'workspaces.tasks.index',
    'workspaces.tasks.store',
    'workspaces.tasks.update',
    'workspaces.tasks.destroy',
    'workspaces.conversations.index',
    'workspaces.trash.index',
    'workspaces.trash.restore',
    'workspaces.trash.destroy',
    'workspaces.data.show',
    'workspaces.exports.store',
    'workspaces.exports.download',
    'workspaces.data.destroy',
    'workspaces.affairs.hints',
    'workspaces.affairs.interests',
    'workspaces.people.index',
    'workspaces.people.show',
    'workspaces.people.comments.store',
    'workspaces.labels.index',
    'workspaces.labels.store',
    'workspaces.labels.update',
    'workspaces.labels.destroy',
    'workspaces.circles.index',
    'workspaces.circles.store',
    'workspaces.circles.update',
    'workspaces.circles.destroy',
    'workspaces.circles.members.store',
    'workspaces.circles.members.destroy',
];

dataset('workspace routes', WORKSPACE_ROUTES);

/**
 * @return array<string, mixed>
 */
function childModelsOf(Workspace $workspace): array
{
    $member = memberOf($workspace, WorkspaceRole::Viewer);
    // Kreise exist only with Kommissionsarbeit on (D-102).
    $workspace->update(['committee_work' => true]);
    $circle = new Circle(['name' => 'Gesundheit']);
    $circle->workspace_id = $workspace->id;
    $circle->save();
    $circle->members()->attach($member->id);
    $invitation = WorkspaceInvitation::factory()->for($workspace)->create();
    $affair = Affair::factory()->create(['workspace_id' => $workspace->id]);
    $vote = Vote::factory()->for_($affair)->create();
    // A text document: some routes are for texts only (D-098).
    $document = new AffairDocument(['kind' => 'text', 'title' => 'Briefing']);
    $document->forceFill(['workspace_id' => $workspace->id, 'affair_id' => $affair->id, 'body_json' => TextDocuments::EMPTY, 'body_html' => '<p></p>', 'version' => 1])->save();
    $version = new AffairDocumentVersion(['affair_document_id' => $document->id, 'version' => 1, 'title' => 'Briefing', 'body_json' => TextDocuments::EMPTY]);
    $version->workspace_id = $workspace->id;
    $version->save();
    $label = Label::factory()->create(['workspace_id' => $workspace->id]);
    $scenario = new Scenario(['name' => 'Variante', 'is_main' => false]);
    $scenario->workspace_id = $workspace->id;
    $scenario->vote_id = $vote->id;
    $scenario->save();
    $comment = new Comment([
        'affair_id' => $affair->id, 'commentable_type' => 'affair', 'commentable_id' => $affair->id, 'kind' => 'note',
        'body_json' => ['type' => 'doc'], 'body_html' => '<p>x</p>', 'body_text' => 'x',
    ]);
    $comment->workspace_id = $workspace->id;
    $comment->setActor('author', $member);
    $comment->save();

    $result = new Result(['title' => 'Eintreten', 'majority_rule' => 'simple']);
    $result->forceFill([
        'workspace_id' => $workspace->id, 'affair_id' => $affair->id,
        'official_vote_id' => OfficialVote::query()->create(['council' => 'NR', 'source' => 'odata', 'source_id' => (string) Str::uuid()])->id,
    ])->save();

    // Something in the trash, and an export (D-111).
    $trashed = Vote::factory()->for_($affair)->create();
    $trashed->delete();
    $export = new WorkspaceExport;
    $export->workspace_id = $workspace->id;
    $export->save();
    $task = new Task(['title' => 'Nachfragen', 'affair_id' => $affair->id]);
    $task->workspace_id = $workspace->id;
    $task->save();

    $link = InviteLink::factory()->forAffair($affair)->create();
    $guest = Guest::factory()->through($link)->create();

    return [
        'result' => $result->id,
        'inviteLink' => $link->id,
        'guest' => $guest->id,
        'member' => $member->id,
        'circle' => $circle->id,
        'invitation' => $invitation->id,
        'affair' => $affair->id,
        'vote' => $vote->id,
        'document' => $document->id,
        'version' => 1,
        'label' => $label->id,
        'scenario' => $scenario->id,
        'comment' => $comment->id,
        'task' => $task->id,
        'item' => "vote:{$trashed->id}",
        'export' => $export->id,
        // Global parliament data, not owned by a workspace.
        'person' => Person::factory()->create()->id,
    ];
}

it('covers every workspace route', function () {
    $names = collect(workspaceRoutes())->map(fn (Route $route) => $route->getName())->sort()->values()->all();

    expect($names)->toEqualCanonicalizing(WORKSPACE_ROUTES);
});

it('reaches the route in the user\'s own workspace (control)', function (string $name) {
    $route = RouteFacade::getRoutes()->getByName($name);
    $mine = Workspace::factory()->create();
    $user = memberOf($mine, WorkspaceRole::Owner);

    $this->actingAs($user);
    $status = callRoute($route, workspaceUrl($route, $mine, childModelsOf($mine)))->status();

    expect($status)->not->toBe(404)->and($status)->toBeLessThan(500);
})->with('workspace routes');

it('returns 404 for a workspace the user is not a member of', function (string $name) {
    $route = RouteFacade::getRoutes()->getByName($name);
    $mine = Workspace::factory()->create();
    $user = memberOf($mine, WorkspaceRole::Owner);
    $foreign = Workspace::factory()->create();

    $this->actingAs($user);
    callRoute($route, workspaceUrl($route, $foreign, childModelsOf($foreign)))->assertNotFound();
})->with('workspace routes');

it('returns 404 for child models from another workspace', function (string $name) {
    $route = RouteFacade::getRoutes()->getByName($name);

    // Parameters that are global parliament data, not owned by a workspace.
    if (array_diff($route->parameterNames(), ['workspace', 'person']) === []) {
        expect(true)->toBeTrue();

        return;
    }

    $mine = Workspace::factory()->create();
    $user = memberOf($mine, WorkspaceRole::Owner);
    $foreign = Workspace::factory()->create();

    $this->actingAs($user);
    callRoute($route, workspaceUrl($route, $mine, childModelsOf($foreign)))->assertNotFound();
})->with('workspace routes');

it('returns 404 for an unknown workspace', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/w/'.Str::random(12))->assertNotFound();
});

it('does not let super admins into workspaces they are not a member of', function () {
    $admin = User::factory()->superAdmin()->withTwoFactor()->create();
    $workspace = Workspace::factory()->create();

    $this->actingAs($admin)->get(route('workspaces.show', $workspace))->assertNotFound();
});

it('lets a deactivated member into no workspace', function () {
    $workspace = Workspace::factory()->create();
    $user = memberOf($workspace, WorkspaceRole::Editor, ['deactivated_at' => now()]);

    $this->actingAs($user)->get(route('workspaces.show', $workspace))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('shares only the user\'s own workspaces with the page', function () {
    $mine = Workspace::factory()->create(['name' => 'Meiner']);
    $user = memberOf($mine);
    Workspace::factory()->create(['name' => 'Fremder']);

    $this->actingAs($user)
        ->get(route('workspaces.show', $mine))
        ->assertInertia(fn ($page) => $page
            ->has('workspaces', 1)
            ->where('workspaces.0.name', 'Meiner')
            ->where('currentWorkspace.slug', $mine->slug));
});

it('starts every request without the previous request\'s workspace', function () {
    $a = Workspace::factory()->create();
    $b = Workspace::factory()->create();
    $user = memberOf($a, WorkspaceRole::Owner);
    $b->addMember($user, WorkspaceRole::Owner);
    $affair = Affair::factory()->create(['workspace_id' => $a->id]);

    $this->actingAs($user)->get(route('workspaces.show', $b))->assertOk();
    $this->get(route('workspaces.affairs.show', [$a, $affair]))->assertOk();
});
