<?php

use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Guests\GuestSession;
use App\Models\Affair;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\LobbywatchGuest;
use App\Models\Parliament\LobbywatchInterest;
use App\Models\Parliament\PersonInterest;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->viewer = memberOf($this->workspace, WorkspaceRole::Viewer);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->person = CouncilMembership::factory()->create(['council' => Council::NR])->person;
    $this->person->update(['person_number' => 3891, 'first_name' => 'Daniel', 'last_name' => 'Jositsch']);
});

function registerTie(int $order, array $data = []): PersonInterest
{
    return PersonInterest::query()->create([
        'parl_id' => sprintf('00000000-0000-0000-0000-%012d', $order),
        'person_id' => test()->person->id, 'organisation' => "Verein {$order}", 'legal_form' => 'Verein',
        'body' => 'Vorstand', 'function' => 'Mitglied', 'paid' => false, 'sort_order' => $order, ...$data,
    ]);
}

function lobbywatchTie(int $id, string $effectiveness, string $branch, array $data = []): LobbywatchInterest
{
    return LobbywatchInterest::query()->create([
        'lobbywatch_id' => $id, 'person_id' => test()->person->id, 'organisation' => "Organisation {$id}",
        'kind' => 'vorstand', 'function' => 'praesident', 'effectiveness' => $effectiveness, 'branch' => $branch, ...$data,
    ]);
}

it('shows the register on the person page, in its order, with the source', function () {
    registerTie(20, ['organisation' => 'Zweiter Verein', 'paid' => true, 'date_from' => '2024-06-01']);
    registerTie(10, ['organisation' => 'Erster Verein', 'body' => 'Keine Angaben']);

    $this->actingAs($this->viewer)->get(route('workspaces.people.show', [$this->workspace, $this->person]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('interests.register.items', 2)
            ->where('interests.register.items.0.organisation', 'Erster Verein')
            ->where('interests.register.items.0.role', 'Mitglied')
            ->where('interests.register.items.1.paid', true)
            ->where('interests.register.items.1.since', '2024-06-01')
            ->where('interests.register.sourceUrl', 'https://www.parlament.ch/de/biografie/name/3891')
            ->whereNot('interests.register.updatedAt', null));
});

it('shows Lobbywatch\'s ties, counts and Branchen separately, high effectiveness first', function () {
    $this->person->update(['lobbywatch_id' => 125]);
    lobbywatchTie(1, 'tief', 'Gesundheit', ['organisation' => 'A-Verein', 'compensation' => 0]);
    lobbywatchTie(2, 'hoch', 'Wirtschaft', ['organisation' => 'Z-AG', 'compensation' => 5000]);
    lobbywatchTie(3, 'tief', 'Gesundheit', ['organisation' => 'B-Verein']);

    $this->actingAs($this->viewer)->get(route('workspaces.people.show', [$this->workspace, $this->person]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('interests.lobbywatch.listed', true)
            ->where('interests.lobbywatch.url', 'https://daten.lobbywatch.ch/de/parlamentarier/125')
            ->where('interests.lobbywatch.total', 3)
            ->where('interests.lobbywatch.counts', ['hoch' => 1, 'mittel' => 0, 'tief' => 2])
            ->where('interests.lobbywatch.branches', [['name' => 'Gesundheit', 'count' => 2], ['name' => 'Wirtschaft', 'count' => 1]])
            ->where('interests.lobbywatch.items.0.organisation', 'Z-AG')
            ->where('interests.lobbywatch.items.0.role', 'Vorstand, Präsident*in')
            ->where('interests.lobbywatch.items.0.compensation', 'CHF 5’000 pro Jahr')
            ->where('interests.lobbywatch.items.1.organisation', 'A-Verein')
            ->where('interests.lobbywatch.items.1.compensation', 'ehrenamtlich')
            ->where('interests.lobbywatch.items.2.compensation', null));
});

it('lists the badge holders Lobbywatch records, with their mandates', function () {
    $this->person->update(['lobbywatch_id' => 125]);
    LobbywatchGuest::query()->create([
        'person_id' => $this->person->id, 'lobbywatch_person_id' => 1326, 'name' => 'Michael, Anna-Lea',
        'function' => 'Persönliche/r Mitarbeiter/in',
        'mandates' => [['organisation' => 'Universität Zürich', 'kind' => 'taetig', 'function' => null, 'branch' => 'Bildung']],
    ]);

    $this->actingAs($this->viewer)->get(route('workspaces.people.show', [$this->workspace, $this->person]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('interests.lobbywatch.guests', 1)
            ->where('interests.lobbywatch.guests.0.name', 'Michael, Anna-Lea')
            ->where('interests.lobbywatch.guests.0.mandates.0', ['organisation' => 'Universität Zürich', 'role' => 'Tätig', 'branch' => 'Bildung']));
});

it('links to a Lobbywatch search for members Lobbywatch does not list', function () {
    $this->actingAs($this->viewer)->get(route('workspaces.people.show', [$this->workspace, $this->person]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('interests.lobbywatch.listed', false)
            ->where('interests.lobbywatch.url', 'https://daten.lobbywatch.ch/de/search?term=Daniel%20Jositsch')
            ->where('interests.lobbywatch.items', [])
            ->where('interests.register.items', []));
});

it('gives the member dialog a shortened version', function () {
    $this->person->update(['lobbywatch_id' => 125]);
    foreach (range(1, 7) as $i) {
        registerTie($i);
    }
    foreach (['Bildung', 'Bildung', 'Gesundheit', 'Kultur', 'Sport'] as $i => $branch) {
        lobbywatchTie($i + 1, $i === 0 ? 'mittel' : 'tief', $branch);
    }

    $this->actingAs($this->viewer)
        ->getJson(route('workspaces.affairs.interests', [$this->workspace, $this->affair, 'person' => $this->person->id]))
        ->assertOk()
        ->assertJsonCount(5, 'register.items')
        ->assertJsonPath('register.total', 7)
        ->assertJsonPath('register.items.0.organisation', 'Verein 1')
        ->assertJsonPath('lobbywatch.counts', ['hoch' => 0, 'mittel' => 1, 'tief' => 4])
        ->assertJsonPath('lobbywatch.branches', [['name' => 'Bildung', 'count' => 2], ['name' => 'Gesundheit', 'count' => 1], ['name' => 'Kultur', 'count' => 1]])
        ->assertJsonMissingPath('lobbywatch.items')
        ->assertJsonMissingPath('lobbywatch.guests');
});

it('keeps the dialog endpoint to members of the workspace', function () {
    $url = route('workspaces.affairs.interests', [$this->workspace, $this->affair, 'person' => $this->person->id]);

    $this->actingAs(memberOf(Workspace::factory()->create(), WorkspaceRole::Editor))->getJson($url)->assertNotFound();
    $this->actingAs($this->viewer)->getJson(route('workspaces.affairs.interests', [$this->workspace, $this->affair]))->assertUnprocessable();
});

it('gives invite-link guests the dialog version too', function () {
    registerTie(1, ['organisation' => 'Öffentlicher Verein']);
    $link = InviteLink::factory()->forAffair($this->affair)->create();
    Guest::factory()->through($link)->withSession(str_repeat('g', 48))->create();

    $this->withCredentials()->withCookie(GuestSession::COOKIE, str_repeat('g', 48))
        ->getJson(route('guest.interests', [$this->affair, 'person' => $this->person->id]))
        ->assertOk()
        ->assertJsonPath('register.items.0.organisation', 'Öffentlicher Verein');
});
