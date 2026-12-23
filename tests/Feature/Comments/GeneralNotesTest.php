<?php

use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\Parliament\Canton;
use App\Models\Parliament\CouncilMembership;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Notifications\MentionedInComment;
use App\Tally\ScenarioRoster;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->viewer = memberOf($this->workspace, WorkspaceRole::Viewer);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => now()->toDateString()]);
    $canton = Canton::query()->create(['parl_number' => 1, 'abbreviation' => 'ZH', 'name_de' => 'Zürich']);
    $this->person = CouncilMembership::factory()->create(['council' => Council::NR, 'canton_id' => $canton->id])->person;
    app(ScenarioRoster::class)->mainScenario($this->vote);
});

function noteBody(string $text, array $extra = []): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text], ...$extra]]]];
}

function generalNote(array $data = [], ?User $as = null, ?Workspace $workspace = null): TestResponse
{
    $workspace ??= test()->workspace;

    return test()->actingAs($as ?? test()->editor)->post(route('workspaces.people.comments.store', [$workspace, test()->person]), [
        'kind' => 'note', 'body' => noteBody('Offen für Tierschutzthemen.'), ...$data,
    ]);
}

it('stores a general note about a member, without an affair', function () {
    generalNote([], $this->viewer)->assertSessionHasNoErrors();

    $note = Comment::query()->sole();
    expect($note->affair_id)->toBeNull()
        ->and($note->commentable_type)->toBe('person')
        ->and($note->commentable_id)->toBe((string) $this->person->id)
        ->and($note->workspace_id)->toBe($this->workspace->id);
});

it('allows general contact logs, without a resulting stance', function () {
    generalNote(['kind' => 'contact_log', 'contact_date' => now()->toDateString(), 'contact_channel' => 'lobby', 'resulting_stance' => 'yes'])
        ->assertSessionHasNoErrors();

    $note = Comment::query()->sole();
    expect($note->contact_channel?->value)->toBe('lobby')->and($note->resulting_stance)->toBeNull();
});

it('accepts replies to general notes of the same person only', function () {
    generalNote();
    $note = Comment::query()->sole();

    generalNote(['parent_id' => $note->id, 'body' => noteBody('Stimmt.')])->assertSessionHasNoErrors();
    expect(Comment::query()->whereNotNull('parent_id')->sole()->affair_id)->toBeNull();

    $other = CouncilMembership::factory()->create()->person;
    $this->post(route('workspaces.people.comments.store', [$this->workspace, $other]), ['kind' => 'note', 'body' => noteBody('x'), 'parent_id' => $note->id])
        ->assertSessionHasErrors('parent_id');
});

it('never stores comments without an affair for other subjects', function () {
    $comment = new Comment([
        'affair_id' => null, 'commentable_type' => 'vote', 'commentable_id' => $this->vote->id, 'kind' => 'note',
        'body_json' => ['type' => 'doc'], 'body_html' => '<p>x</p>', 'body_text' => 'x',
    ]);
    $comment->workspace_id = $this->workspace->id;
    $comment->setActor('author', $this->editor);

    expect(fn () => DB::transaction(fn () => $comment->save()))->toThrow(QueryException::class);
});

describe('roll-up with general notes (D-058)', function () {
    beforeEach(function () {
        generalNote(['body' => noteBody('allgemeine Notiz')]);
        $this->actingAs($this->editor)->post(route('workspaces.affairs.comments.store', [$this->workspace, $this->affair]), [
            'subject_type' => 'person', 'subject_id' => (string) $this->person->id, 'kind' => 'note', 'body' => noteBody('im Geschäft'),
        ]);
        // Another workspace's note about the same member.
        $foreign = Workspace::factory()->create();
        generalNote(['body' => noteBody('fremd')], memberOf($foreign, WorkspaceRole::Editor), $foreign);
        $this->actingAs($this->viewer);
    });

    function bodies(array $threads): array
    {
        return collect($threads)->map(fn ($c) => strip_tags((string) $c['html']))->sort()->values()->all();
    }

    it('shows general notes on the person page, with the affair comments, from this workspace only', function () {
        $this->get(route('workspaces.people.show', [$this->workspace, $this->person]))
            ->assertInertia(function ($page) {
                $comments = $page->toArray()['props']['comments'];
                expect(bodies($comments))->toBe(['allgemeine Notiz', 'im Geschäft'])
                    ->and(collect($comments)->firstWhere('affair', null))->not->toBeNull();
            });
    });

    it('keeps them out of the affair and vote comment lists, but shows them in the member dialog data', function () {
        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))->assertInertia(fn ($page) => expect(bodies($page->toArray()['props']['comments']))->toBe(['im Geschäft']));

        $this->get(route('workspaces.affairs.votes.show', [$this->workspace, $this->affair, $this->vote]))->assertInertia(function ($page) {
            $props = $page->toArray()['props'];
            expect(bodies($props['comments']))->toBe(['im Geschäft'])
                ->and(bodies($props['personNotes']))->toBe(['allgemeine Notiz']);
        });
    });
});

it('links mentions in general notes to the person page', function () {
    generalNote(['body' => noteBody('Bitte melden: ', [['type' => 'mention', 'attrs' => ['id' => $this->viewer->id, 'label' => 'x']]])]);

    Notification::assertSentTo($this->viewer, MentionedInComment::class, fn (MentionedInComment $n) => str_contains($n->toArray($this->viewer)['url'], "/people/{$this->person->id}#comment-"));
});

it('lists today\'s members with what the workspace knows', function () {
    $this->actingAs($this->editor)->put(route('workspaces.affairs.owners.update', [$this->workspace, $this->affair]), ['person_id' => $this->person->id, 'user_ids' => [$this->editor->id]]);
    generalNote();
    CouncilMembership::factory()->create(['council' => Council::SR, 'end_date' => '2020-01-01']); // former member, not listed

    $this->get(route('workspaces.people.index', $this->workspace))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('people/Index')
            ->has('members', 1)
            ->where('members.0.id', $this->person->id)
            ->where('members.0.mine', true)
            ->where('members.0.comments', 1));
});
