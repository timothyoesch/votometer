<?php

use App\Actions\Workspaces\RemoveMember;
use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Guests\GuestSession;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\NotificationPreference;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialChange;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Notifications\DailyDigest;
use App\Notifications\MentionedInComment;
use App\Notifications\RepliedToComment;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/*
 * Notifications (D-107): the bell, e-mails with or without the comment
 * text, preferences per workspace, following a Geschäft and the digest.
 */

beforeEach(function () {
    $this->workspace = Workspace::factory()->create(['name' => 'Team Anna', 'committee_work' => true]);
    $this->author = memberOf($this->workspace, WorkspaceRole::Editor, ['name' => 'Alex Autor']);
    $this->reader = memberOf($this->workspace, WorkspaceRole::Editor, ['name' => 'Rita Leserin']);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id, 'title' => 'Pelzimport', 'short_number' => '25.059']);
    $this->person = CouncilMembership::factory()->create(['council' => Council::NR])->person_id;
});

function ntBody(string $text, ?User $mention = null): array
{
    $content = [['type' => 'text', 'text' => $text]];
    if ($mention !== null) {
        $content[] = ['type' => 'mention', 'attrs' => ['id' => $mention->id, 'label' => $mention->name]];
    }

    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => $content]]];
}

function ntPost(User $as, array $data): TestResponse
{
    return test()->actingAs($as)->post(route('workspaces.affairs.comments.store', [test()->workspace, test()->affair]), [
        'subject_type' => 'affair', 'subject_id' => test()->affair->id, 'kind' => 'note', ...$data,
    ]);
}

function ntMail(object $notification, User $to): string
{
    return (string) $notification->toMail($to)->render();
}

describe('mentions and replies', function () {
    it('always rings the bell, and e-mails with the comment text if wanted', function () {
        Notification::fake();
        ntPost($this->author, ['body' => ntBody('Bitte [prüfen](https://example.test) ', $this->reader)])->assertSessionHasNoErrors();

        Notification::assertSentTo($this->reader, MentionedInComment::class, function (MentionedInComment $n) {
            $html = ntMail($n, $this->reader);

            return $n->via($this->reader) === ['database', 'broadcast', 'mail']
                && str_contains($html, 'Alex Autor')
                && str_contains($html, '25.059 Pelzimport')
                // Markdown in the comment stays literal: no link to example.test.
                && ! str_contains($html, 'href="https://example.test"')
                && str_contains($html, '/benachrichtigungen/'.$this->reader->id.'?signature=');
        });
    });

    it('rings only the bell when e-mails are off', function () {
        Notification::fake();
        NotificationPreference::for($this->reader, $this->workspace->id)->fill(['mentions' => false])->save();

        ntPost($this->author, ['body' => ntBody('Hallo ', $this->reader)]);

        Notification::assertSentTo($this->reader, MentionedInComment::class, fn ($n) => $n->via($this->reader) === ['database', 'broadcast']);
    });

    it('sends only a link for contact logs', function () {
        Notification::fake();
        ntPost($this->author, [
            'subject_type' => 'person', 'subject_id' => (string) $this->person, 'kind' => 'contact_log',
            'contact_date' => today()->toDateString(), 'contact_channel' => 'conversation',
            'body' => ntBody('Vertrauliches Gespräch ', $this->reader),
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($this->reader, MentionedInComment::class, function ($n) {
            $html = ntMail($n, $this->reader);

            return ! str_contains($html, 'Vertrauliches') && ! str_contains($html, 'Pelzimport') && str_contains($html, 'Den Inhalt siehst du in Votometer');
        });
    });

    it('notifies the author replied to, once, and never guests or oneself', function () {
        Notification::fake();
        ntPost($this->author, ['body' => ntBody('Frage')]);
        $parent = Comment::query()->sole();

        ntPost($this->reader, ['body' => ntBody('Antwort'), 'parent_id' => $parent->id]);
        Notification::assertSentTo($this->author, RepliedToComment::class, fn ($n) => str_contains(ntMail($n, $this->author), 'Antwort'));

        // Mentioned in the reply: only the mention.
        ntPost($this->reader, ['body' => ntBody('Nochmals ', $this->author), 'parent_id' => $parent->id]);
        Notification::assertSentToTimes($this->author, RepliedToComment::class, 1);
        Notification::assertSentToTimes($this->author, MentionedInComment::class, 1);

        // One's own thread.
        ntPost($this->author, ['body' => ntBody('Ergänzung'), 'parent_id' => $parent->id]);
        Notification::assertSentToTimes($this->author, RepliedToComment::class, 1);
    });

    it('respects the reply preference', function () {
        Notification::fake();
        NotificationPreference::for($this->author, $this->workspace->id)->fill(['replies' => false])->save();
        ntPost($this->author, ['body' => ntBody('Frage')]);

        ntPost($this->reader, ['body' => ntBody('Antwort'), 'parent_id' => Comment::query()->sole()->id]);

        Notification::assertSentTo($this->author, RepliedToComment::class, fn ($n) => $n->via($this->author) === ['database', 'broadcast']);
    });
});

describe('Kommission content', function () {
    beforeEach(function () {
        $this->spk = kommission('SPK-N', Council::NR);
        $this->author->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        acceptCommitteeAgreement($this->author);
        $this->reader->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        acceptCommitteeAgreement($this->reader);
        $this->circle = circleIn($this->workspace, 'Staatspolitik', [$this->spk], [$this->author, $this->reader]);
        $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt', 'title' => 'GEHEIM']);
        $this->vote->forceFill(['committee_id' => $this->spk->id])->save();
    });

    it('sends only a link, to the Entscheid page', function () {
        Notification::fake();
        ntPost($this->author, ['subject_type' => 'vote', 'subject_id' => $this->vote->id, 'body' => ntBody('Aus der Sitzung? Nein. ', $this->reader)])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($this->reader, MentionedInComment::class, function ($n) {
            $html = ntMail($n, $this->reader);

            return ! str_contains($html, 'Sitzung') && ! str_contains($html, 'Pelzimport')
                && str_contains($n->toArray($this->reader)['url'], "/votes/{$this->vote->id}#comment-");
        });
    });

    it('notifies nobody who may not see it', function () {
        Notification::fake();
        $outsider = memberOf($this->workspace, WorkspaceRole::Editor);

        ntPost($this->author, ['subject_type' => 'vote', 'subject_id' => $this->vote->id, 'body' => ntBody('Hallo ', $outsider)]);

        Notification::assertNotSentTo($outsider, MentionedInComment::class);
    });

    it('shows nothing of it in the bell of someone who lost access', function () {
        ntPost($this->author, ['subject_type' => 'vote', 'subject_id' => $this->vote->id, 'body' => ntBody('Notiz ', $this->reader)]);
        $this->circle->members()->detach($this->reader->id);

        $item = $this->actingAs($this->reader)->getJson(route('notifications.index'))->assertOk()->json('items.0');

        expect($item)->toMatchArray(['kind' => 'mention', 'where' => null, 'excerpt' => null, 'gone' => true]);
    });
});

describe('the bell', function () {
    it('lists, counts and marks notifications as read', function () {
        ntPost($this->author, ['body' => ntBody('Bitte lesen ', $this->reader)]);
        $this->travel(1)->seconds();
        ntPost($this->author, ['body' => ntBody('Und das auch ', $this->reader)]);

        $this->actingAs($this->reader)->get(route('workspaces.show', $this->workspace))
            ->assertInertia(fn ($page) => $page->where('notifications.unread', 2));

        $data = $this->getJson(route('notifications.index'))->assertOk()->json();
        expect($data['unread'])->toBe(2)
            ->and($data['items'])->toHaveCount(2)
            ->and($data['items'][0])->toMatchArray(['kind' => 'mention', 'author' => 'Alex Autor', 'workspace' => 'Team Anna', 'where' => '25.059 Pelzimport', 'read' => false])
            ->and($data['items'][0]['excerpt'])->toContain('Und das auch');

        $this->postJson(route('notifications.read', $data['items'][0]['id']))->assertOk()->assertJson(['unread' => 1]);
        $this->postJson(route('notifications.read-all'))->assertOk()->assertJson(['unread' => 0]);

        // Someone else's notification.
        $this->actingAs($this->author)->postJson(route('notifications.read', $data['items'][0]['id']))->assertNotFound();
    });

    it('shows a deleted comment as gone', function () {
        ntPost($this->author, ['body' => ntBody('Weg damit ', $this->reader)]);
        Comment::query()->sole()->delete();

        expect($this->actingAs($this->reader)->getJson(route('notifications.index'))->json('items.0'))
            ->toMatchArray(['excerpt' => null, 'gone' => true]);
    });

    it('lets only the user listen to their channel', function () {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
        ]);
        app(BroadcastManager::class)->forgetDrivers();
        require base_path('routes/channels.php');

        $auth = fn (User $as, User $of) => $this->actingAs($as)->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-App.Models.User.{$of->id}"]);
        $auth($this->reader, $this->reader)->assertOk();
        $auth($this->author, $this->reader)->assertForbidden();
    });
});

describe('preferences', function () {
    it('shows the defaults per workspace and saves changes', function () {
        $this->actingAs($this->reader)->get(route('notifications.edit'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('settings/Notifications')
                ->where('workspaces.0.name', 'Team Anna')
                ->where('workspaces.0.preferences', ['mentions' => true, 'replies' => true, 'digest_changes' => false, 'digest_people' => false, 'digest_followed' => false, 'digest_tasks' => false]));

        $this->put(route('notifications.update'), ['workspace_id' => $this->workspace->id, 'mentions' => false, 'replies' => true, 'digest_changes' => true, 'digest_people' => false, 'digest_followed' => true, 'digest_tasks' => false])
            ->assertSessionHasNoErrors();
        expect(NotificationPreference::for($this->reader, $this->workspace->id))
            ->mentions->toBeFalse()->digest_changes->toBeTrue()->digest_followed->toBeTrue();

        $other = Workspace::factory()->create();
        $this->put(route('notifications.update'), ['workspace_id' => $other->id, 'mentions' => false, 'replies' => true, 'digest_changes' => true, 'digest_people' => false, 'digest_followed' => true])
            ->assertSessionHasErrors('workspace_id');
    });

    it('opens from the signed link in e-mails without a login', function () {
        $this->get(route('notifications.manage', $this->reader))->assertForbidden();

        $url = URL::signedRoute('notifications.manage', ['user' => $this->reader->id]);
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('notifications/Manage')->where('name', 'Rita Leserin'));

        $update = URL::signedRoute('notifications.manage.update', ['user' => $this->reader->id]);
        $this->post($update, ['workspace_id' => $this->workspace->id, 'mentions' => false, 'replies' => false, 'digest_changes' => false, 'digest_people' => false, 'digest_followed' => false, 'digest_tasks' => false])
            ->assertSessionHasNoErrors();
        expect(NotificationPreference::for($this->reader, $this->workspace->id)->replies)->toBeFalse();

        // A signature for one user doesn't fit another.
        $this->post(str_replace("/{$this->reader->id}?", "/{$this->author->id}?", $update), ['workspace_id' => $this->workspace->id])->assertForbidden();
    });

    it('forgets preferences and follows when someone leaves the workspace', function () {
        NotificationPreference::for($this->reader, $this->workspace->id)->fill(['digest_changes' => true])->save();
        $this->actingAs($this->reader)->post(route('workspaces.affairs.follow.store', [$this->workspace, $this->affair]));

        app(RemoveMember::class)->handle($this->workspace, $this->reader, null);

        expect(NotificationPreference::query()->count())->toBe(0)
            ->and(DB::table('affair_followers')->count())->toBe(0);
    });
});

describe('following a Geschäft', function () {
    it('follows and unfollows', function () {
        $this->actingAs($this->reader)->post(route('workspaces.affairs.follow.store', [$this->workspace, $this->affair]))->assertRedirect();
        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))->assertInertia(fn ($page) => $page->where('following', true));

        $this->delete(route('workspaces.affairs.follow.destroy', [$this->workspace, $this->affair]))->assertRedirect();
        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))->assertInertia(fn ($page) => $page->where('following', false));
    });

    it('is not for guests', function () {
        $browser = str_repeat('n', 48);
        Guest::factory()->through(InviteLink::factory()->forAffair($this->affair)->create())->withSession($browser)->create();

        $this->withCookie(GuestSession::COOKIE, $browser)->get(route('guest.affair', $this->affair))
            ->assertInertia(fn ($page) => $page->where('following', null));
    });
});

describe('the daily digest', function () {
    beforeEach(function () {
        Notification::fake();
        $this->official = OfficialAffair::query()->create(['parl_business_id' => 20250059, 'short_number' => '25.059', 'title_de' => 'Pelzimport']);
        $this->affair->forceFill(['official_affair_id' => $this->official->id])->save();
        NotificationPreference::for($this->reader, $this->workspace->id)
            ->fill(['digest_changes' => true, 'digest_people' => true, 'digest_followed' => true])->save();
    });

    it('sends nothing when nothing is new', function () {
        $this->artisan('votometer:digest')->assertSuccessful();

        Notification::assertNothingSent();
        expect(NotificationPreference::for($this->reader, $this->workspace->id)->digest_sent_at)->not->toBeNull();
    });

    it('collects changes, comments on one\'s members and in followed Geschäfte', function () {
        OfficialChange::query()->create(['official_affair_id' => $this->official->id, 'kind' => 'status', 'old' => ['status' => 'Im Rat noch nicht behandelt'], 'new' => ['status' => 'Erledigt'], 'detected_at' => now()]);
        // Not every change: titles stay out.
        OfficialChange::query()->create(['official_affair_id' => $this->official->id, 'kind' => 'title', 'old' => ['title' => 'A'], 'new' => ['title' => 'B'], 'detected_at' => now()]);

        DB::table('affair_member_owners')->insert(['workspace_id' => $this->workspace->id, 'affair_id' => $this->affair->id, 'person_id' => $this->person, 'user_id' => $this->reader->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->reader)->post(route('workspaces.affairs.follow.store', [$this->workspace, $this->affair]));

        ntPost($this->author, ['subject_type' => 'person', 'subject_id' => (string) $this->person, 'body' => ntBody('Zur Person')]);
        ntPost($this->author, [
            'subject_type' => 'person', 'subject_id' => (string) $this->person, 'kind' => 'contact_log',
            'contact_date' => today()->toDateString(), 'contact_channel' => 'conversation', 'body' => ntBody('Vertraulich'),
        ]);
        ntPost($this->author, ['body' => ntBody('Zum Geschäft')]);
        // One's own comments don't count.
        ntPost($this->reader, ['body' => ntBody('Von mir')]);

        $this->travel(1)->minutes();
        $this->artisan('votometer:digest')->assertSuccessful();

        Notification::assertSentTo($this->reader, DailyDigest::class, function (DailyDigest $digest) {
            $html = ntMail($digest, $this->reader);

            return count($digest->sections['changes']) === 1
                && str_contains($html, 'Erledigt')
                && count($digest->sections['people']) === 2
                && str_contains($html, 'Zur Person')
                && ! str_contains($html, 'Vertraulich')
                && str_contains($html, 'hat einen Kontakt protokolliert')
                && count($digest->sections['followed']) === 1
                && str_contains($html, 'Zum Geschäft')
                && ! str_contains($html, 'Von mir')
                && $digest->toMail($this->reader)->subject === 'Votometer: Deine Tageszusammenfassung';
        });
        Notification::assertNotSentTo($this->author, DailyDigest::class);

        // The next one starts where this one ended.
        Notification::fake();
        $this->travel(1)->days();
        $this->artisan('votometer:digest')->assertSuccessful();
        Notification::assertNothingSent();
    });

    it('never contains Kommission content', function () {
        $spk = kommission('SPK-N', Council::NR);
        circleIn($this->workspace, 'Staatspolitik', [$spk], [$this->author]);
        $this->author->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        acceptCommitteeAgreement($this->author);
        $vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt']);
        $vote->forceFill(['committee_id' => $spk->id])->save();
        $this->actingAs($this->reader)->post(route('workspaces.affairs.follow.store', [$this->workspace, $this->affair]));

        ntPost($this->author, ['subject_type' => 'vote', 'subject_id' => $vote->id, 'body' => ntBody('GEHEIM')])->assertSessionHasNoErrors();

        $this->travel(1)->minutes();
        $this->artisan('votometer:digest')->assertSuccessful();
        Notification::assertNotSentTo($this->reader, DailyDigest::class);
    });
});
