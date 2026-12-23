<?php

use App\Enums\ContactChannel;
use App\Enums\Council;
use App\Enums\Stance;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Comment;
use App\Models\Label;
use App\Models\Parliament\Canton;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Notifications\MentionedInComment;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->workspace = Workspace::factory()->create();
    $this->owner = memberOf($this->workspace, WorkspaceRole::Owner, ['name' => 'Olivia Owner']);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor, ['name' => 'Eva Editor']);
    $this->viewer = memberOf($this->workspace, WorkspaceRole::Viewer, ['name' => 'Vera Viewer']);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => '2026-12-12']);

    $canton = Canton::query()->create(['parl_number' => 1, 'abbreviation' => 'ZH', 'name_de' => 'Zürich']);
    $this->person = CouncilMembership::factory()->create(['council' => Council::NR, 'canton_id' => $canton->id])->person;
    $this->scenario = app(ScenarioRoster::class)->mainScenario($this->vote);
});

function body(string $text, array $extra = []): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text], ...$extra]]]];
}

function postComment(array $data, ?User $as = null, ?Affair $affair = null): TestResponse
{
    $affair ??= test()->affair;

    return test()->actingAs($as ?? test()->editor)->post(route('workspaces.affairs.comments.store', [$affair->workspace->slug, $affair]), [
        'subject_type' => 'affair', 'subject_id' => $affair->id, 'kind' => 'note', 'body' => body('Hallo'), ...$data,
    ]);
}

function pageComments(string $url): array
{
    $comments = [];
    test()->get($url)->assertOk()->assertInertia(function ($page) use (&$comments) {
        $comments = $page->toArray()['props']['comments'];
    });

    return $comments;
}

it('lets every member comment, viewers too', function () {
    postComment(['body' => body('Zuerst die Kommission überzeugen.')], $this->viewer)->assertSessionHasNoErrors();

    $comment = Comment::query()->sole();
    expect($comment->body_html)->toBe('<p>Zuerst die Kommission überzeugen.</p>')
        ->and($comment->actorIs('author', $this->viewer))->toBeTrue()
        ->and($comment->workspace_id)->toBe($this->workspace->id);
});

it('refuses comments with unsupported content', function () {
    postComment(['body' => ['type' => 'doc', 'content' => [['type' => 'iframe']]]])->assertSessionHasErrors('body');
    postComment(['body' => body('')])->assertSessionHasErrors('body');
});

it('refuses subjects from another affair', function () {
    $otherAffair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $otherVote = Vote::factory()->for_($otherAffair)->create();
    $otherScenario = app(ScenarioRoster::class)->mainScenario($otherVote);

    postComment(['subject_type' => 'vote', 'subject_id' => $otherVote->id])->assertSessionHasErrors('subject_id');
    postComment(['subject_type' => 'scenario', 'subject_id' => $otherScenario->id])->assertSessionHasErrors('subject_id');
    postComment(['subject_type' => 'affair', 'subject_id' => $otherAffair->id])->assertSessionHasErrors('subject_id');
});

it('answers in threads of one level, on the same subject', function () {
    postComment(['subject_type' => 'vote', 'subject_id' => $this->vote->id]);
    $parent = Comment::query()->sole();

    postComment(['parent_id' => $parent->id, 'subject_type' => 'affair', 'subject_id' => $this->affair->id, 'body' => body('Einverstanden')])->assertSessionHasNoErrors();
    $reply = Comment::query()->whereNotNull('parent_id')->sole();

    expect($reply->commentable_type)->toBe('vote')->and($reply->commentable_id)->toBe($this->vote->id);
    postComment(['parent_id' => $reply->id])->assertSessionHasErrors('parent_id');
});

describe('roll-up rule (Phase 8 acceptance)', function () {
    beforeEach(function () {
        $other = Vote::factory()->for_($this->affair)->create(['title' => 'Andere Abstimmung']);
        $otherAffair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);

        postComment(['body' => body('zum Geschäft')]);
        postComment(['subject_type' => 'vote', 'subject_id' => $this->vote->id, 'body' => body('zur Abstimmung')]);
        postComment(['subject_type' => 'scenario', 'subject_id' => $this->scenario->id, 'body' => body('zum Szenario')]);
        postComment(['subject_type' => 'person', 'subject_id' => (string) $this->person->id, 'body' => body('zur Person')]);
        postComment(['subject_type' => 'vote', 'subject_id' => $other->id, 'body' => body('zur anderen Abstimmung')]);
        postComment(['subject_type' => 'person', 'subject_id' => (string) $this->person->id, 'body' => body('zur Person in anderem Geschäft')], affair: $otherAffair);

        // The same person, commented on in another workspace.
        $foreign = Workspace::factory()->create();
        $foreignAffair = Affair::factory()->create(['workspace_id' => $foreign->id]);
        postComment(['subject_type' => 'person', 'subject_id' => (string) $this->person->id, 'body' => body('fremder Arbeitsbereich')], memberOf($foreign, WorkspaceRole::Editor), $foreignAffair);

        $this->actingAs($this->viewer);
    });

    function texts(array $threads): array
    {
        return collect($threads)->map(fn ($c) => strip_tags((string) $c['html']))->sort()->values()->all();
    }

    it('shows all comments of the affair on the affair page', function () {
        expect(texts(pageComments(route('workspaces.affairs.show', [$this->workspace, $this->affair]))))
            ->toBe(['zum Geschäft', 'zum Szenario', 'zur Abstimmung', 'zur Person', 'zur anderen Abstimmung']);
    });

    it('shows comments on the vote, its scenarios and on persons (this affair) on the vote page', function () {
        expect(texts(pageComments(route('workspaces.affairs.votes.show', [$this->workspace, $this->affair, $this->vote]))))
            ->toBe(['zum Szenario', 'zur Abstimmung', 'zur Person']);
    });

    it('shows the person\'s comments across the workspace\'s affairs, never from other workspaces', function () {
        $threads = pageComments(route('workspaces.people.show', [$this->workspace, $this->person]));

        expect(texts($threads))->toBe(['zur Person', 'zur Person in anderem Geschäft'])
            ->and(collect($threads)->pluck('subject.label')->unique()->all())->toBe([$this->person->full_name]);
    });
});

describe('contact log', function () {
    function contact(array $data = [], ?User $as = null): TestResponse
    {
        return postComment([
            'kind' => 'contact_log', 'subject_type' => 'person', 'subject_id' => (string) test()->person->id,
            'contact_date' => '2026-12-10', 'contact_channel' => 'lobby', 'body' => body('Kurz in der Wandelhalle.'), ...$data,
        ], $as);
    }

    it('stores date and channel and needs a person', function () {
        contact()->assertSessionHasNoErrors();
        expect(Comment::query()->sole()->only('contact_channel'))->toEqual(['contact_channel' => ContactChannel::Lobby]);

        contact(['contact_date' => null])->assertSessionHasErrors('contact_date');
        contact(['contact_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('contact_date');
        postComment(['kind' => 'contact_log', 'contact_date' => '2026-12-10', 'contact_channel' => 'phone'])->assertSessionHasErrors('kind');
    });

    it('writes the resulting stance into the main scenario, with history', function () {
        contact(['resulting_stance' => 'lean_yes', 'resulting_vote_id' => $this->vote->id])->assertSessionHasNoErrors();

        $assessment = Assessment::query()->where('scenario_id', $this->scenario->id)->where('person_id', $this->person->id)->sole();
        $comment = Comment::query()->sole();

        expect($assessment->stance)->toBe(Stance::LeanYes)
            ->and($assessment->source?->value)->toBe('direct_contact')
            ->and($comment->resulting_batch_id)->toBe(AssessmentEvent::query()->sole()->batch_id);
    });

    it('does not let viewers change stances through a contact log', function () {
        contact(['resulting_stance' => 'yes', 'resulting_vote_id' => $this->vote->id], $this->viewer)->assertSessionHasErrors('resulting_stance');

        expect(Comment::query()->count())->toBe(0)
            ->and(Assessment::query()->where('person_id', $this->person->id)->value('stance'))->toBe(Stance::Unknown);
    });

    it('refuses a locked main scenario and votes of other affairs', function () {
        $this->scenario->forceFill(['locked_at' => now()])->save();
        contact(['resulting_stance' => 'yes', 'resulting_vote_id' => $this->vote->id])->assertSessionHasErrors('resulting_stance');

        $foreignVote = Vote::factory()->for_(Affair::factory()->create(['workspace_id' => $this->workspace->id]))->create();
        contact(['resulting_stance' => 'yes', 'resulting_vote_id' => $foreignVote->id])->assertSessionHasErrors('resulting_vote_id');
    });
});

describe('mentions', function () {
    function mention(User $user): array
    {
        return ['type' => 'mention', 'attrs' => ['id' => $user->id, 'label' => $user->name]];
    }

    it('notifies mentioned members once, with the comment text (D-107)', function () {
        postComment(['body' => body('Bitte übernehmen: ', [mention($this->owner), mention($this->editor)])]);

        Notification::assertSentTo($this->owner, MentionedInComment::class, function (MentionedInComment $n) {
            $mail = $n->toMail($this->owner);

            return $mail->subject === 'Votometer: Neue Erwähnung'
                && str_contains(implode(' ', $mail->introLines), 'übernehmen')
                && str_contains($mail->actionUrl, '#comment-');
        });
        // Not the author.
        Notification::assertNotSentTo($this->editor, MentionedInComment::class);

        $comment = Comment::query()->sole();
        $this->actingAs($this->editor)->patch(route('workspaces.comments.update', [$this->workspace, $comment]), ['body' => body('Neu: ', [mention($this->owner), mention($this->viewer)])]);

        Notification::assertSentToTimes($this->owner, MentionedInComment::class, 1);
        Notification::assertSentTo($this->viewer, MentionedInComment::class);
    });

    it('ignores people outside the workspace', function () {
        $stranger = User::factory()->create(['name' => 'Fremde Person']);

        postComment(['body' => body('Hallo ', [mention($stranger)])]);

        Notification::assertNothingSent();
        expect(Comment::query()->sole()->body_html)->not->toContain('data-user-id');
    });
});

describe('editing and deleting', function () {
    beforeEach(function () {
        postComment(['body' => body('Original')]);
        $this->comment = Comment::query()->sole();
    });

    it('lets only the author edit', function () {
        $this->actingAs($this->owner)->patch(route('workspaces.comments.update', [$this->workspace, $this->comment]), ['body' => body('X')])->assertForbidden();

        $this->actingAs($this->editor)->patch(route('workspaces.comments.update', [$this->workspace, $this->comment]), ['body' => body('Korrigiert')])->assertRedirect();
        expect($this->comment->refresh()->body_text)->toBe('Korrigiert')->and($this->comment->edited_at)->not->toBeNull();
    });

    it('lets the author and owners delete, nobody else', function () {
        $this->actingAs($this->viewer)->delete(route('workspaces.comments.destroy', [$this->workspace, $this->comment]))->assertForbidden();
        $this->actingAs($this->owner)->delete(route('workspaces.comments.destroy', [$this->workspace, $this->comment]))->assertRedirect();

        expect(Comment::query()->count())->toBe(0)
            ->and(Activity::query()->where('event', 'comment.deleted')->exists())->toBeTrue();
    });

    it('keeps a deleted comment as «gelöscht» while it has replies', function () {
        postComment(['parent_id' => $this->comment->id, 'body' => body('Antwort')], $this->viewer);
        $this->actingAs($this->editor)->delete(route('workspaces.comments.destroy', [$this->workspace, $this->comment]));

        $threads = pageComments(route('workspaces.affairs.show', [$this->workspace, $this->affair]));
        expect($threads)->toHaveCount(1)
            ->and($threads[0]['deleted'])->toBeTrue()
            ->and($threads[0]['html'])->toBeNull()
            ->and($threads[0]['replies'][0]['html'])->toBe('<p>Antwort</p>');
    });
});

describe('owners and hints', function () {
    it('assigns «Pat*in» per member, only workspace members', function () {
        $url = route('workspaces.affairs.owners.update', [$this->workspace, $this->affair]);

        $this->actingAs($this->editor)->put($url, ['person_id' => $this->person->id, 'user_ids' => [$this->editor->id, $this->owner->id]])->assertRedirect();
        $this->put($url, ['person_id' => $this->person->id, 'user_ids' => [User::factory()->create()->id]])->assertSessionHasErrors('user_ids.0');
        $this->actingAs($this->viewer)->put($url, ['person_id' => $this->person->id, 'user_ids' => []])->assertForbidden();

        $this->actingAs($this->viewer)
            ->get(route('workspaces.affairs.votes.show', [$this->workspace, $this->affair, $this->vote]))
            ->assertInertia(fn ($page) => $page->where("owners.{$this->person->id}", [$this->editor->id, $this->owner->id]));
    });

    it('hints at the stance on affairs sharing a label, from this workspace only', function () {
        $label = Label::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Tierschutz']);
        $this->affair->labels()->sync([$label->id]);

        $related = Affair::factory()->create(['workspace_id' => $this->workspace->id, 'title' => 'Verwandtes Geschäft']);
        $related->labels()->sync([$label->id]);
        $relatedVote = Vote::factory()->for_($related)->create(['our_position' => 'no']);
        app(AssessmentService::class)->apply(app(ScenarioRoster::class)->mainScenario($relatedVote), [new AssessmentChange($this->person->id, Stance::Yes)], $this->editor);

        $unrelated = Vote::factory()->for_(Affair::factory()->create(['workspace_id' => $this->workspace->id]))->create();
        app(AssessmentService::class)->apply(app(ScenarioRoster::class)->mainScenario($unrelated), [new AssessmentChange($this->person->id, Stance::No)], $this->editor);

        $this->actingAs($this->viewer)
            ->getJson(route('workspaces.affairs.hints', [$this->workspace, $this->affair]).'?person='.$this->person->id)
            ->assertOk()
            ->assertJsonCount(1, 'hints')
            ->assertJsonPath('hints.0.affair.title', 'Verwandtes Geschäft')
            ->assertJsonPath('hints.0.stance', 'yes')
            ->assertJsonPath('hints.0.forUs', false)
            ->assertJsonPath('hints.0.shared', ['Tierschutz']);
    });
});

it('shows the person timeline from this workspace only', function () {
    app(AssessmentService::class)->apply($this->scenario, [new AssessmentChange($this->person->id, Stance::No)], $this->editor);

    $foreign = Workspace::factory()->create();
    $foreignEditor = memberOf($foreign, WorkspaceRole::Editor);
    $foreignVote = Vote::factory()->for_(Affair::factory()->create(['workspace_id' => $foreign->id]))->create();
    app(AssessmentService::class)->apply(app(ScenarioRoster::class)->mainScenario($foreignVote), [new AssessmentChange($this->person->id, Stance::Yes)], $foreignEditor);

    $this->actingAs($this->viewer)
        ->get(route('workspaces.people.show', [$this->workspace, $this->person]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('people/Show')
            ->has('events', 1)
            ->where('events.0.new', 'no')
            ->where('events.0.affair.id', $this->affair->id)
            ->has('assessments', 1));
});
