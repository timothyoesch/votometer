<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\VerifyEmailAddress;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

// Copied invitation links and unverified accounts (D-092).

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

function mailedInvitation(Workspace $workspace, string $email = 'neu@beispiel.ch', WorkspaceRole $role = WorkspaceRole::Editor): WorkspaceInvitation
{
    return WorkspaceInvitation::factory()->for($workspace)->withToken('mail-token')->create(['email' => $email, 'role' => $role]);
}

/**
 * Asks for a copied link as $actor and returns its token.
 */
function copyLinkToken(User $actor, WorkspaceInvitation $invitation): string
{
    test()->actingAs($actor)
        ->post(route('workspaces.invitations.link', [$invitation->workspace, $invitation]))
        ->assertSessionHasNoErrors();

    $url = data_get(session()->all(), 'inertia.flash_data.invitationLink.url');
    expect($url)->toBeString();

    return basename(parse_url($url, PHP_URL_PATH));
}

function registerVia(string $token): void
{
    test()->post(route('invitations.register', $token), [
        'name' => 'Neue Person',
        'password' => 'ein-langes-Passwort-2026',
        'password_confirmation' => 'ein-langes-Passwort-2026',
    ])->assertSessionHasNoErrors();
}

describe('copying a link', function () {
    it('gives a second token next to the e-mailed one', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        $invitation = mailedInvitation($workspace);

        $token = copyLinkToken($owner, $invitation);

        expect($token)->not->toBe('mail-token')
            ->and(WorkspaceInvitation::findByToken($token)?->is($invitation))->toBeTrue()
            ->and(WorkspaceInvitation::findByToken('mail-token')?->is($invitation))->toBeTrue()
            ->and($invitation->refresh()->isCopyToken($token))->toBeTrue()
            ->and($invitation->isCopyToken('mail-token'))->toBeFalse();
    });

    it('replaces the earlier copied link but keeps the e-mailed one', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        $invitation = mailedInvitation($workspace);

        $first = copyLinkToken($owner, $invitation);
        $second = copyLinkToken($owner, $invitation);

        expect(WorkspaceInvitation::findByToken($first))->toBeNull()
            ->and(WorkspaceInvitation::findByToken($second)?->is($invitation))->toBeTrue()
            ->and(WorkspaceInvitation::findByToken('mail-token')?->is($invitation))->toBeTrue();

        $this->post(route('logout'));
        $this->get(route('invitations.show', $first))
            ->assertInertia(fn (Assert $page) => $page->where('status', 'invalid'));
    });

    it('kills both links when the invitation is revoked', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        $invitation = mailedInvitation($workspace);
        $copied = copyLinkToken($owner, $invitation);

        $this->actingAs($owner)->delete(route('workspaces.invitations.destroy', [$workspace, $invitation]));
        $this->post(route('logout'));

        foreach (['mail-token', $copied] as $token) {
            $this->get(route('invitations.show', $token))
                ->assertInertia(fn (Assert $page) => $page->where('status', 'invalid'));
        }
    });

    it('lets a copied link expire with the invitation', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        $invitation = mailedInvitation($workspace);
        $copied = copyLinkToken($owner, $invitation);

        $this->travel(WorkspaceInvitation::VALID_DAYS + 1)->days();
        $this->post(route('logout'));

        $this->get(route('invitations.show', $copied))
            ->assertInertia(fn (Assert $page) => $page->where('status', 'invalid'));
    });

    it('refuses links for closed invitations and owner invitations', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        $revoked = WorkspaceInvitation::factory()->for($workspace)->revoked()->create();
        $forOwner = mailedInvitation($workspace, 'chefin@beispiel.ch', WorkspaceRole::Owner);

        foreach ([$revoked, $forOwner] as $invitation) {
            $this->actingAs($owner)
                ->post(route('workspaces.invitations.link', [$workspace, $invitation]))
                ->assertSessionHasErrors('invitation');

            expect($invitation->refresh()->copy_token_hash)->toBeNull();
        }
    });

    it('lets editors copy links but not viewers', function () {
        $workspace = Workspace::factory()->create();
        $invitation = mailedInvitation($workspace);

        copyLinkToken(memberOf($workspace, WorkspaceRole::Editor), $invitation);

        $this->actingAs(memberOf($workspace, WorkspaceRole::Viewer))
            ->post(route('workspaces.invitations.link', [$workspace, $invitation]))
            ->assertForbidden();
    });

    it('logs the copy without the token', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        $invitation = mailedInvitation($workspace);

        $token = copyLinkToken($owner, $invitation);

        $entry = Activity::query()->where('event', 'workspace.invitation_link_copied')->sole();
        expect($entry->properties['invitation_id'])->toBe($invitation->id)
            ->and($entry->causer->is($owner))->toBeTrue()
            ->and(json_encode($entry->properties))->not->toContain($token)
            ->and(json_encode($entry->properties))->not->toContain($invitation->refresh()->copy_token_hash);
    });

    it('never exposes the token hashes', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        $invitation = mailedInvitation($workspace);
        copyLinkToken($owner, $invitation);

        $json = json_encode($invitation->refresh()->toArray());

        expect($json)->not->toContain('copy_token_hash')->and($json)->not->toContain('token_hash');
    });

    it('offers the link only for invitations below owner', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        mailedInvitation($workspace);
        WorkspaceInvitation::factory()->for($workspace)->withToken('owner-token')
            ->create(['email' => 'chefin@beispiel.ch', 'role' => WorkspaceRole::Owner]);

        $this->actingAs($owner)->get(route('workspaces.members.index', $workspace))
            ->assertInertia(fn (Assert $page) => $page
                ->where('invitations', fn ($invitations) => collect($invitations)
                    ->mapWithKeys(fn ($i) => [$i['email'] => $i['canCopyLink']])
                    ->sortKeys()->all() === ['chefin@beispiel.ch' => false, 'neu@beispiel.ch' => true]));
    });
});

describe('sending', function () {
    it('queues the invitation mail encrypted', function () {
        expect(class_implements(WorkspaceInvitationNotification::class))
            ->toContain(ShouldQueue::class, ShouldBeEncrypted::class)
            ->and(class_implements(VerifyEmailAddress::class))->toContain(ShouldQueue::class);
    });

    it('keeps the invitation and offers the link when sending fails', function () {
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Mailserver weg'));

        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);

        $this->actingAs($owner)
            ->post(route('workspaces.invitations.store', $workspace), ['email' => 'neu@beispiel.ch', 'role' => 'editor'])
            ->assertSessionHasNoErrors();

        $invitation = WorkspaceInvitation::query()->sole();
        expect($invitation->isPending())->toBeTrue()
            ->and(data_get(session()->all(), 'inertia.flash_data.invitationSent.id'))->toBe($invitation->id);
    });
});

describe('verification per path', function () {
    it('creates an unverified account through a copied link and sends a confirmation mail', function () {
        $workspace = Workspace::factory()->create();
        $copied = copyLinkToken(memberOf($workspace, WorkspaceRole::Owner), mailedInvitation($workspace));
        $this->post(route('logout'));

        $this->get(route('invitations.show', $copied))
            ->assertInertia(fn (Assert $page) => $page->where('status', 'register')->where('viaCopyLink', true));
        registerVia($copied);

        $user = User::query()->where('email', 'neu@beispiel.ch')->sole();
        expect($user->hasVerifiedEmail())->toBeFalse()
            ->and($user->isActivated())->toBeTrue()
            ->and($workspace->roleOf($user))->toBe(WorkspaceRole::Editor)
            ->and(Activity::query()->where('event', 'workspace.invitation_accepted')->sole()->properties['via'])
            ->toBe('copied_link');
        Notification::assertSentTo($user, VerifyEmailAddress::class);
    });

    it('creates a verified account through the e-mailed link', function () {
        $workspace = Workspace::factory()->create();
        mailedInvitation($workspace);

        registerVia('mail-token');

        $user = User::query()->where('email', 'neu@beispiel.ch')->sole();
        expect($user->hasVerifiedEmail())->toBeTrue();
        Notification::assertNotSentTo($user, VerifyEmailAddress::class);
    });

    it('confirms the address when an unverified user accepts by e-mail', function () {
        $workspace = Workspace::factory()->create();
        $user = User::factory()->unverified()->create(['email' => 'neu@beispiel.ch']);
        mailedInvitation($workspace);

        $this->actingAs($user)->post(route('invitations.accept', 'mail-token'))->assertSessionHasNoErrors();

        expect($user->refresh()->hasVerifiedEmail())->toBeTrue()
            ->and($user->isMemberOf($workspace))->toBeTrue();
    });
});

describe('limits for unverified accounts', function () {
    it('lets them work in their workspace and shows the banner data', function () {
        $workspace = Workspace::factory()->create();
        $user = memberOf($workspace, WorkspaceRole::Editor, ['email_verified_at' => null]);

        $this->actingAs($user)->get(route('workspaces.show', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email_verified_at', null));
    });

    it('asks them to confirm before joining a further workspace by copied link', function () {
        $first = Workspace::factory()->create();
        $user = memberOf($first, WorkspaceRole::Editor, ['email' => 'neu@beispiel.ch', 'email_verified_at' => null]);
        $second = Workspace::factory()->create();
        $copied = copyLinkToken(memberOf($second, WorkspaceRole::Owner), mailedInvitation($second));

        $this->actingAs($user)->get(route('invitations.show', $copied))
            ->assertInertia(fn (Assert $page) => $page->where('status', 'verify_first'));
        $this->actingAs($user)->post(route('invitations.accept', $copied))->assertSessionHasErrors('invitation');

        expect($user->isMemberOf($second))->toBeFalse();

        // The e-mailed link of the same invitation works and confirms the address.
        $this->actingAs($user)->post(route('invitations.accept', 'mail-token'))->assertSessionHasNoErrors();
        expect($user->isMemberOf($second))->toBeTrue()->and($user->refresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('lets a verified user accept a copied link', function () {
        $first = Workspace::factory()->create();
        $user = memberOf($first, WorkspaceRole::Editor, ['email' => 'neu@beispiel.ch']);
        $second = Workspace::factory()->create();
        $copied = copyLinkToken(memberOf($second, WorkspaceRole::Owner), mailedInvitation($second));

        $this->actingAs($user)->post(route('invitations.accept', $copied))->assertSessionHasNoErrors();

        expect($user->isMemberOf($second))->toBeTrue();
    });

    it('does not let them create workspaces', function () {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post(route('workspaces.store'), ['name' => 'Eigener Bereich'])->assertForbidden();
        $this->actingAs($user)->get(route('workspaces.index'))
            ->assertInertia(fn (Assert $page) => $page->where('canCreate', false));
    });

    it('does not let them become owner', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        $user = memberOf($workspace, WorkspaceRole::Editor, ['email_verified_at' => null]);

        $this->actingAs($owner)
            ->patch(route('workspaces.members.update', [$workspace, $user]), ['role' => 'owner'])
            ->assertSessionHasErrors();

        expect($workspace->roleOf($user))->toBe(WorkspaceRole::Editor);

        $this->actingAs($owner)->get(route('workspaces.members.index', $workspace))
            ->assertInertia(fn (Assert $page) => $page->where(
                'members',
                fn ($members) => collect($members)->firstWhere('id', $user->id)['verified'] === false,
            ));
    });
});
