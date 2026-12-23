<?php

use App\Documents\TextDocuments;
use App\Enums\Council;
use App\Enums\Stance;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\Comment;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use App\Models\Task;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/*
 * «Meine Gespräche» and the print view (D-108).
 */

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00');
    $this->workspace = Workspace::factory()->create(['committee_work' => true]);
    $this->me = memberOf($this->workspace, WorkspaceRole::Editor, ['name' => 'Pia Patin']);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id, 'title' => 'Pelzimport', 'short_number' => '25.059']);
    [$this->anna, $this->beat, $this->cleo, $this->dora] = array_map(
        // Fixed names: ties are ordered by name.
        fn (string $last) => tap(CouncilMembership::factory()->create(['council' => Council::NR])->person_id, fn (int $id) => Person::query()->whereKey($id)->update(['last_name' => $last])),
        ['Ammann', 'Bürki', 'Caflisch', 'Dietrich'],
    );
    $this->soon = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt', 'title' => 'Gesamtabstimmung', 'planned_date' => '2027-01-14', 'roster_date' => '2027-01-10']);
    $this->later = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'eintreten', 'title' => 'Eintreten', 'planned_date' => '2027-03-01', 'roster_date' => '2027-01-10']);
});

function cpOwn(int ...$people): void
{
    foreach ($people as $person) {
        DB::table('affair_member_owners')->insert([
            'workspace_id' => test()->workspace->id, 'affair_id' => test()->affair->id, 'person_id' => $person,
            'user_id' => test()->me->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

/**
 * @param  array<int, Stance>  $stances
 */
function cpAssess(Vote $vote, array $stances, ?User $by = null): void
{
    $by ??= test()->me;
    $scenario = app(ScenarioRoster::class)->mainScenario($vote, $by);
    app(AssessmentService::class)->apply($scenario, array_map(fn (int $p, Stance $s) => new AssessmentChange($p, $s), array_keys($stances), $stances), $by);
}

function cpContact(int $person, string $date, ?string $context = null): void
{
    $comment = new Comment([
        'affair_id' => test()->affair->id, 'commentable_type' => 'person', 'commentable_id' => (string) $person, 'kind' => 'contact_log',
        'contact_date' => $date, 'contact_channel' => 'conversation', 'body_json' => ['type' => 'doc'], 'body_html' => '<p>GEHEIMER INHALT</p>', 'body_text' => 'GEHEIMER INHALT',
        'context_vote_id' => $context,
    ]);
    $comment->workspace_id = test()->workspace->id;
    $comment->setActor('author', test()->me);
    $comment->save();
}

describe('«Meine Gespräche»', function () {
    it('lists my members, most urgent first, with last contact and open tasks', function () {
        cpOwn($this->anna, $this->beat, $this->cleo, $this->dora);
        // Anna: firm on both. Beat: leaning soon. Cleo: open only later. Dora: firm soon, open later.
        cpAssess($this->soon, [$this->anna => Stance::Yes, $this->beat => Stance::LeanNo, $this->cleo => Stance::Yes, $this->dora => Stance::No]);
        cpAssess($this->later, [$this->anna => Stance::Yes, $this->dora => Stance::Unknown]);
        cpContact($this->beat, '2027-01-02');
        cpContact($this->beat, '2027-01-08');
        $task = new Task(['title' => 'Nachfragen', 'person_id' => $this->beat]);
        $task->forceFill(['workspace_id' => $this->workspace->id])->save();

        $people = $this->actingAs($this->me)->get(route('workspaces.conversations.index', $this->workspace))
            ->assertOk()->viewData('page')['props']['people'];

        expect(collect($people)->pluck('id')->all())->toBe([$this->beat, $this->cleo, $this->dora, $this->anna])
            ->and($people[0])->toMatchArray(['lastContact' => '2027-01-08', 'nextDate' => '2027-01-14', 'urgentDate' => '2027-01-14', 'openTasks' => 1])
            ->and($people[0]['entscheide'][0])->toMatchArray(['title' => 'Gesamtabstimmung', 'stance' => 'lean_no', 'firm' => false])
            ->and($people[3]['urgentDate'])->toBeNull();
    });

    it('shows only my own members and nothing from Kommissionen', function () {
        cpOwn($this->anna);
        $spk = kommission('SPK-N', Council::NR);
        $secret = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt', 'title' => 'GEHEIM', 'planned_date' => '2027-01-11']);
        $secret->forceFill(['committee_id' => $spk->id])->save();
        cpContact($this->anna, '2027-01-09', $secret->id);
        $other = memberOf($this->workspace, WorkspaceRole::Editor);
        DB::table('affair_member_owners')->insert(['workspace_id' => $this->workspace->id, 'affair_id' => $this->affair->id, 'person_id' => $this->beat, 'user_id' => $other->id, 'created_at' => now(), 'updated_at' => now()]);

        $props = $this->actingAs($this->me)->get(route('workspaces.conversations.index', $this->workspace))->viewData('page')['props'];

        expect(collect($props['people'])->pluck('id')->all())->toBe([$this->anna])
            ->and($props['people'][0]['lastContact'])->toBeNull()
            ->and(json_encode($props))->not->toContain('GEHEIM');
    });
});

describe('the print view', function () {
    beforeEach(function () {
        cpOwn($this->anna);
        cpAssess($this->soon, [$this->anna => Stance::Yes, $this->beat => Stance::LeanNo, $this->cleo => Stance::No]);
        cpContact($this->anna, '2027-01-08');
        $this->url = route('workspaces.affairs.votes.print', [$this->workspace, $this->affair, $this->soon]);
    });

    it('prints the count, members by Fraktion, Pat*innen and last contacts, without comments', function () {
        $html = $this->actingAs($this->me)->get($this->url)->assertOk()->getContent();

        expect($html)
            ->toContain('NR – Gesamtabstimmung')
            ->toContain('25.059 Pelzimport')
            ->toContain('data-test="print-headline"')
            ->toContain('Pia Patin')
            ->toContain('08.01.2027')
            ->toContain('class="highlight"')
            ->not->toContain('GEHEIMER INHALT')
            ->not->toContain('Vertraulich');
        expect(substr_count($html, 'data-test="print-member"'))->toBe(4);
    });

    it('prints another scenario on request, but only one of this Entscheid', function () {
        $main = $this->soon->mainScenario()->sole();
        $this->actingAs($this->me)->get($this->url.'?scenario='.$main->id)->assertOk()->assertSee($main->name);

        $foreign = app(ScenarioRoster::class)->mainScenario($this->later, $this->me);
        $this->get($this->url.'?scenario='.$foreign->id)->assertNotFound();
    });

    it('prints a confidentiality footer for a Kommissions-Entscheid', function () {
        $spk = kommission('SPK-N', Council::NR);
        $insider = User::factory()->withTwoFactor()->withCommitteeAgreement()->create();
        $this->workspace->addMember($insider, WorkspaceRole::Editor);
        circleIn($this->workspace, 'Staatspolitik', [$spk], [$insider]);
        $secret = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt']);
        $secret->forceFill(['committee_id' => $spk->id])->save();
        $url = route('workspaces.affairs.votes.print', [$this->workspace, $this->affair, $secret]);

        $this->actingAs($insider)->get($url)->assertOk()->assertSee('Art. 47 ParlG')->assertSee('Staatspolitik');
        $this->actingAs($this->me)->get($url)->assertNotFound();
    });

    it('turns the same page into a PDF through Gotenberg', function () {
        config(['votometer.gotenberg.url' => 'http://gotenberg:3000']);
        Http::fake(['gotenberg:3000/*' => Http::response('%PDF-1.7 fake', 200, ['Content-Type' => 'application/pdf'])]);

        $this->actingAs($this->me)->get($this->url)->assertSee('Als PDF herunterladen');
        $response = $this->get(route('workspaces.affairs.votes.print.pdf', [$this->workspace, $this->affair, $this->soon]))->assertOk();

        expect($response->headers->get('Content-Type'))->toBe('application/pdf')
            ->and($response->headers->get('Content-Disposition'))->toContain('25059-gesamtabstimmung.pdf')
            ->and($response->getContent())->toStartWith('%PDF');
        Http::assertSent(function (ClientRequest $request) {
            $file = collect($request->data())->firstWhere('name', 'files');

            return str_ends_with($request->url(), '/forms/chromium/convert/html')
                && $file !== null && str_contains($file['contents'], 'NR – Gesamtabstimmung')
                // The PDF has no toolbar and loads nothing.
                && ! str_contains($file['contents'], 'id="print-button"');
        });
    });

    it('falls back to browser printing when Gotenberg is unavailable', function () {
        config(['votometer.gotenberg.url' => 'http://gotenberg:3000']);
        Http::fake(['gotenberg:3000/*' => Http::response('down', 503)]);

        $this->actingAs($this->me)->get(route('workspaces.affairs.votes.print.pdf', [$this->workspace, $this->affair, $this->soon]))
            ->assertRedirect($this->url);
        $this->get($this->url)->assertSee('Drucken Sie die Seite über den Browser');

        // Without Gotenberg, no PDF link at all.
        config(['votometer.gotenberg.url' => null]);
        $this->get($this->url)->assertDontSee('Als PDF herunterladen');
    });
});

it('turns a text document into a PDF', function () {
    config(['votometer.gotenberg.url' => 'http://gotenberg:3000']);
    Http::fake(['gotenberg:3000/*' => Http::response('%PDF-1.7 doc', 200)]);
    $document = new AffairDocument(['kind' => 'text', 'title' => 'Argumentarium']);
    $document->forceFill(['workspace_id' => $this->workspace->id, 'affair_id' => $this->affair->id, 'body_json' => TextDocuments::EMPTY, 'body_html' => '<p>Unsere Argumente</p>', 'version' => 1])->save();

    $response = $this->actingAs($this->me)->get(route('workspaces.affairs.documents.pdf', [$this->workspace, $this->affair, $document]))->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('argumentarium.pdf');
    Http::assertSent(fn (ClientRequest $request) => str_contains(collect($request->data())->firstWhere('name', 'files')['contents'], 'Unsere Argumente'));
});
