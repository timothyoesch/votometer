<?php

use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\NotificationPreference;
use App\Models\Parliament\CouncilMembership;
use App\Models\Task;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Notifications\DailyDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/*
 * Tasks (D-108): created from several places, ticked off by their
 * assignee, Kommission tasks only for those who may see them.
 */

beforeEach(function () {
    $this->workspace = Workspace::factory()->create(['committee_work' => true]);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor, ['name' => 'Edi Editor']);
    $this->viewer = memberOf($this->workspace, WorkspaceRole::Viewer, ['name' => 'Vera Viewer']);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id, 'title' => 'Pelzimport']);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt']);
    $this->person = CouncilMembership::factory()->create(['council' => Council::NR])->person_id;
});

function tkStore(array $data, ?User $as = null): TestResponse
{
    $as ??= test()->editor;

    return test()->actingAs($as)->post(route('workspaces.tasks.store', test()->workspace), ['title' => 'Nachfragen', 'assignee_id' => $as->id, ...$data]);
}

function tkPage(string $route, array $params = []): array
{
    return test()->get(route($route, [test()->workspace, ...$params]))->assertOk()->viewData('page')['props'];
}

describe('creating and changing', function () {
    it('creates tasks linked to a Geschäft, an Entscheid and a member', function () {
        tkStore(['affair_id' => $this->affair->id])->assertSessionHasNoErrors();
        // An Entscheid brings its Geschäft along.
        tkStore(['vote_id' => $this->vote->id, 'person_id' => $this->person, 'assignee_id' => $this->viewer->id, 'due_on' => '2027-01-15'])->assertSessionHasNoErrors();
        tkStore(['person_id' => $this->person])->assertSessionHasNoErrors();

        expect(Task::query()->count())->toBe(3);
        $linked = Task::query()->whereNotNull('vote_id')->sole();
        expect($linked)
            ->affair_id->toBe($this->affair->id)
            ->person_id->toBe($this->person)
            ->assignee_id->toBe($this->viewer->id)
            ->and($linked->due_on->toDateString())->toBe('2027-01-15');
    });

    it('shows them where they belong', function () {
        tkStore(['affair_id' => $this->affair->id, 'title' => 'Zum Geschäft'])->assertSessionHasNoErrors();
        tkStore(['vote_id' => $this->vote->id, 'person_id' => $this->person, 'title' => 'Zum Entscheid und Mitglied']);
        tkStore(['person_id' => $this->person, 'title' => 'Nur zum Mitglied']);

        $titles = fn (array $tasks) => collect($tasks)->pluck('title')->sort()->values()->all();

        expect($titles(tkPage('workspaces.affairs.show', [$this->affair])['tasks']))->toBe(['Zum Entscheid und Mitglied', 'Zum Geschäft'])
            ->and($titles(tkPage('workspaces.affairs.votes.show', [$this->affair, $this->vote])['tasks']))->toBe(['Zum Entscheid und Mitglied', 'Zum Geschäft'])
            ->and($titles(tkPage('workspaces.people.show', [$this->person])['tasks']))->toBe(['Nur zum Mitglied', 'Zum Entscheid und Mitglied']);
    });

    it('refuses links outside the workspace and assignees who aren\'t members', function () {
        $other = Affair::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);

        tkStore(['affair_id' => $other->id])->assertSessionHasErrors('affair_id');
        tkStore(['assignee_id' => User::factory()->create()->id])->assertSessionHasErrors('assignee_id');
        tkStore(['person_id' => 999999])->assertSessionHasErrors('person_id');
        tkStore(['title' => ''])->assertSessionHasErrors('title');
    });

    it('lets editors write, and the assignee tick off', function () {
        tkStore(['assignee_id' => $this->viewer->id]);
        $task = Task::query()->sole();

        tkStore([], $this->viewer)->assertForbidden();
        $this->actingAs($this->viewer)->patch(route('workspaces.tasks.update', [$this->workspace, $task]), ['title' => 'Anders'])->assertForbidden();

        $this->patch(route('workspaces.tasks.update', [$this->workspace, $task]), ['done' => true])->assertRedirect();
        expect($task->fresh())->done_at->not->toBeNull()->done_by->toBe($this->viewer->id);

        $this->patch(route('workspaces.tasks.update', [$this->workspace, $task]), ['done' => false]);
        expect($task->fresh()->done_at)->toBeNull();

        // Someone else's task: viewers can't.
        tkStore(['assignee_id' => $this->editor->id]);
        $foreign = Task::query()->where('assignee_id', $this->editor->id)->sole();
        $this->actingAs($this->viewer)->patch(route('workspaces.tasks.update', [$this->workspace, $foreign]), ['done' => true])->assertForbidden();

        $this->actingAs($this->editor)->delete(route('workspaces.tasks.destroy', [$this->workspace, $task]))->assertRedirect();
        expect(Task::query()->count())->toBe(1);
    });
});

describe('the page «Aufgaben»', function () {
    it('lists mine or all, open or done, overdue first', function () {
        $this->travelTo('2027-01-10 09:00');
        tkStore(['title' => 'Später', 'due_on' => '2027-02-01']);
        tkStore(['title' => 'Ohne Datum']);
        tkStore(['title' => 'Überfällig', 'due_on' => '2027-01-05']);
        tkStore(['title' => 'Bald', 'due_on' => '2027-01-12']);
        tkStore(['title' => 'Für Vera', 'assignee_id' => $this->viewer->id]);
        tkStore(['title' => 'Erledigt']);
        $this->patch(route('workspaces.tasks.update', [$this->workspace, Task::query()->where('title', 'Erledigt')->sole()]), ['done' => true]);

        $props = tkPage('workspaces.tasks.index');
        expect(collect($props['tasks'])->pluck('title')->all())->toBe(['Überfällig', 'Bald', 'Später', 'Ohne Datum'])
            ->and($props['tasks'][0]['overdue'])->toBeTrue()
            ->and($props['filter'])->toBe(['scope' => 'mine', 'state' => 'open']);

        expect(collect(tkPage('workspaces.tasks.index', ['scope' => 'all'])['tasks'])->pluck('title'))->toContain('Für Vera')
            ->and(collect(tkPage('workspaces.tasks.index', ['state' => 'done'])['tasks'])->pluck('title')->all())->toBe(['Erledigt']);
    });
});

describe('Kommission tasks', function () {
    beforeEach(function () {
        $spk = kommission('SPK-N', Council::NR);
        $this->insider = User::factory()->withTwoFactor()->withCommitteeAgreement()->create();
        $this->workspace->addMember($this->insider, WorkspaceRole::Editor);
        circleIn($this->workspace, 'Staatspolitik', [$spk], [$this->insider]);
        $this->secret = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt']);
        $this->secret->forceFill(['committee_id' => $spk->id])->save();

        tkStore(['vote_id' => $this->secret->id, 'person_id' => $this->person, 'title' => 'GEHEIM-AUFGABE', 'assignee_id' => $this->insider->id], $this->insider)->assertSessionHasNoErrors();
        $this->task = Task::query()->sole();
    });

    it('are invisible to everyone outside the Kreis', function () {
        $this->actingAs($this->editor);
        expect(json_encode(tkPage('workspaces.tasks.index', ['scope' => 'all'])))->not->toContain('GEHEIM');
        $this->patch(route('workspaces.tasks.update', [$this->workspace, $this->task]), ['done' => true])->assertNotFound();
        tkStore(['vote_id' => $this->secret->id])->assertSessionHasErrors('vote_id');
    });

    it('stay out of rule-2 places, even for Kreis members', function () {
        $this->actingAs($this->insider);

        expect(collect(tkPage('workspaces.tasks.index')['tasks'])->pluck('title')->all())->toBe(['GEHEIM-AUFGABE'])
            ->and(collect(tkPage('workspaces.affairs.votes.show', [$this->affair, $this->secret])['tasks'])->pluck('title')->all())->toBe(['GEHEIM-AUFGABE'])
            ->and(json_encode(tkPage('workspaces.affairs.show', [$this->affair])['tasks']))->not->toContain('GEHEIM')
            ->and(json_encode(tkPage('workspaces.people.show', [$this->person])['tasks']))->not->toContain('GEHEIM');
    });

    it('appear in the digest as a link only', function () {
        Notification::fake();
        $this->task->forceFill(['due_on' => today()])->save();
        NotificationPreference::for($this->insider, $this->workspace->id)->fill(['digest_tasks' => true])->save();

        $this->artisan('votometer:digest')->assertSuccessful();

        Notification::assertSentTo($this->insider, DailyDigest::class, function (DailyDigest $d) {
            $html = (string) $d->toMail($this->insider)->render();

            return ! str_contains($html, 'GEHEIM') && str_contains($html, 'Kommissions-Entscheid');
        });
    });
});

it('puts due and overdue tasks into the digest, every day while open', function () {
    Notification::fake();
    $this->travelTo('2027-01-10 07:00');
    NotificationPreference::for($this->editor, $this->workspace->id)->fill(['digest_tasks' => true])->save();
    tkStore(['title' => 'Heute', 'due_on' => '2027-01-10', 'assignee_id' => $this->editor->id]);
    tkStore(['title' => 'Gestern', 'due_on' => '2027-01-09', 'assignee_id' => $this->editor->id]);
    tkStore(['title' => 'Morgen', 'due_on' => '2027-01-11', 'assignee_id' => $this->editor->id]);
    tkStore(['title' => 'Für Vera', 'due_on' => '2027-01-09', 'assignee_id' => $this->viewer->id]);

    $this->artisan('votometer:digest')->assertSuccessful();

    Notification::assertSentTo($this->editor, DailyDigest::class, function (DailyDigest $d) {
        $html = (string) $d->toMail($this->editor)->render();

        return collect($d->sections['tasks'])->pluck('text')->all() === ['Gestern', 'Heute']
            && str_contains($html, 'überfällig seit 09.01.2027')
            && str_contains($html, 'heute fällig');
    });

    // Still open the next day: still in it.
    Notification::fake();
    $this->travelTo('2027-01-11 07:00');
    $this->artisan('votometer:digest')->assertSuccessful();
    Notification::assertSentTo($this->editor, DailyDigest::class, fn (DailyDigest $d) => count($d->sections['tasks']) === 3);
});
