<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

function pendingInvitation(Workspace $workspace, string $email, WorkspaceRole $role = WorkspaceRole::Editor, string $token = 'token-123'): WorkspaceInvitation
{
    return WorkspaceInvitation::factory()->for($workspace)->withToken($token)->create([
        'email' => $email,
        'role' => $role,
    ]);
}

it('sends an invitation by e-mail', function () {
    $workspace = Workspace::factory()->create(['name' => 'Allianz Geheim']);
    $owner = memberOf($workspace, WorkspaceRole::Owner);

    $this->actingAs($owner)
        ->post(route('workspaces.invitations.store', $workspace), ['email' => 'Neu@Beispiel.ch', 'role' => 'viewer'])
        ->assertSessionHasNoErrors();

    $invitation = WorkspaceInvitation::query()->sole();
    expect($invitation->email)->toBe('neu@beispiel.ch')
        ->and($invitation->role)->toBe(WorkspaceRole::Viewer)
        ->and($invitation->isPending())->toBeTrue();

    Notification::assertSentOnDemand(
        WorkspaceInvitationNotification::class,
        function (WorkspaceInvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($invitation) {
            $mail = $notification->toMail($notifiable);

            // The token in the link matches the stored hash; the mail doesn't name the workspace.
            preg_match('#/invitations/([^/?\s]+)#', $mail->actionUrl, $match);

            return $notifiable->routes['mail'] === 'neu@beispiel.ch'
                && WorkspaceInvitation::findByToken($match[1])?->is($invitation)
                && ! str_contains($mail->subject.implode(' ', $mail->introLines), 'Allianz Geheim');
        },
    );
});

it('lets editors invite editors and viewers but not owners', function () {
    $workspace = Workspace::factory()->create();
    $editor = memberOf($workspace, WorkspaceRole::Editor);

    $this->actingAs($editor)
        ->post(route('workspaces.invitations.store', $workspace), ['email' => 'a@beispiel.ch', 'role' => 'editor'])
        ->assertSessionHasNoErrors();

    $this->actingAs($editor)
        ->post(route('workspaces.invitations.store', $workspace), ['email' => 'b@beispiel.ch', 'role' => 'owner'])
        ->assertSessionHasErrors('role');

    expect(WorkspaceInvitation::query()->count())->toBe(1);
});

it('does not let viewers invite', function () {
    $workspace = Workspace::factory()->create();
    $viewer = memberOf($workspace, WorkspaceRole::Viewer);

    $this->actingAs($viewer)
        ->post(route('workspaces.invitations.store', $workspace), ['email' => 'a@beispiel.ch', 'role' => 'viewer'])
        ->assertForbidden();

    Notification::assertNothingSent();
});

it('rejects inviting an existing member', function () {
    $workspace = Workspace::factory()->create();
    $owner = memberOf($workspace, WorkspaceRole::Owner);
    $member = memberOf($workspace, WorkspaceRole::Viewer);

    $this->actingAs($owner)
        ->post(route('workspaces.invitations.store', $workspace), ['email' => strtoupper($member->email), 'role' => 'editor'])
        ->assertSessionHasErrors('email');
});

it('replaces an earlier pending invitation for the same address', function () {
    $workspace = Workspace::factory()->create();
    $owner = memberOf($workspace, WorkspaceRole::Owner);
    $old = pendingInvitation($workspace, 'neu@beispiel.ch');

    $this->actingAs($owner)
        ->post(route('workspaces.invitations.store', $workspace), ['email' => 'neu@beispiel.ch', 'role' => 'viewer']);

    expect($old->refresh()->revoked_at)->not->toBeNull()
        ->and(WorkspaceInvitation::query()->pending()->count())->toBe(1);
});

it('lets inviters revoke invitations', function () {
    $workspace = Workspace::factory()->create();
    $editor = memberOf($workspace, WorkspaceRole::Editor);
    $invitation = pendingInvitation($workspace, 'neu@beispiel.ch');

    $this->actingAs($editor)
        ->delete(route('workspaces.invitations.destroy', [$workspace, $invitation]))
        ->assertRedirect();

    expect($invitation->refresh()->isPending())->toBeFalse();
    $this->get(route('invitations.show', 'token-123'))
        ->assertInertia(fn ($page) => $page->where('status', 'invalid'));
});

it('shows the right step for each visitor', function (?string $who, string $status) {
    $workspace = Workspace::factory()->create();
    pendingInvitation($workspace, 'neu@beispiel.ch');

    if ($who === 'invitee') {
        $this->actingAs(User::factory()->create(['email' => 'neu@beispiel.ch']));
    } elseif ($who === 'other') {
        $this->actingAs(User::factory()->create());
    } elseif ($who === 'existing') {
        User::factory()->create(['email' => 'neu@beispiel.ch']);
    }

    $this->get(route('invitations.show', 'token-123'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('invitations/Show')->where('status', $status));
})->with([
    'signed in as invitee' => ['invitee', 'accept'],
    'signed in as someone else' => ['other', 'wrong_account'],
    'guest with an account' => ['existing', 'login'],
    'new person' => [null, 'register'],
]);

it('treats unknown, expired, revoked and used tokens as invalid', function (string $state) {
    $workspace = Workspace::factory()->create();
    $factory = WorkspaceInvitation::factory()->for($workspace)->withToken('token-123');

    if ($state !== 'unknown') {
        $factory->{$state}()->create();
    }

    $this->get(route('invitations.show', 'token-123'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('status', 'invalid')->missing('invitation'));
})->with(['unknown', 'expired', 'revoked', 'accepted']);

it('adds a signed-in invitee to the workspace', function () {
    $workspace = Workspace::factory()->create();
    pendingInvitation($workspace, 'neu@beispiel.ch', WorkspaceRole::Viewer);
    $user = User::factory()->create(['email' => 'Neu@Beispiel.ch']);

    $this->actingAs($user)
        ->post(route('invitations.accept', 'token-123'))
        ->assertRedirect(route('workspaces.show', $workspace));

    expect($workspace->roleOf($user))->toBe(WorkspaceRole::Viewer)
        ->and(WorkspaceInvitation::query()->sole()->accepted_by)->toBe($user->id);

    // A used link can't be accepted again.
    $this->actingAs($user)->post(route('invitations.accept', 'token-123'))->assertSessionHasErrors('invitation');
});

it('does not let another account accept the invitation', function () {
    $workspace = Workspace::factory()->create();
    pendingInvitation($workspace, 'neu@beispiel.ch');
    $other = User::factory()->create();

    $this->actingAs($other)
        ->post(route('invitations.accept', 'token-123'))
        ->assertSessionHasErrors('invitation');

    expect($other->isMemberOf($workspace))->toBeFalse();
});

it('keeps the role of someone who is already a member', function () {
    $workspace = Workspace::factory()->create();
    $owner = memberOf($workspace, WorkspaceRole::Owner, ['email' => 'neu@beispiel.ch']);
    pendingInvitation($workspace, 'neu@beispiel.ch', WorkspaceRole::Viewer);

    $this->actingAs($owner)->post(route('invitations.accept', 'token-123'));

    expect($workspace->roleOf($owner))->toBe(WorkspaceRole::Owner);
});

it('creates an account for a new invitee', function () {
    $workspace = Workspace::factory()->create();
    pendingInvitation($workspace, 'neu@beispiel.ch');

    $this->post(route('invitations.register', 'token-123'), [
        'name' => 'Neue Person',
        'password' => 'ein-langes-Passwort-2026',
        'password_confirmation' => 'ein-langes-Passwort-2026',
    ])->assertRedirect(route('workspaces.show', $workspace));

    $user = User::query()->where('email', 'neu@beispiel.ch')->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeTrue()
        ->and($workspace->roleOf($user))->toBe(WorkspaceRole::Editor);
});

it('does not create an account from an invalid invitation', function () {
    $workspace = Workspace::factory()->create();
    WorkspaceInvitation::factory()->for($workspace)->withToken('token-123')->expired()->create(['email' => 'neu@beispiel.ch']);

    $this->post(route('invitations.register', 'token-123'), [
        'name' => 'Neue Person',
        'password' => 'ein-langes-Passwort-2026',
        'password_confirmation' => 'ein-langes-Passwort-2026',
    ])->assertSessionHasErrors();

    expect(User::query()->where('email', 'neu@beispiel.ch')->exists())->toBeFalse();
    $this->assertGuest();
});

it('throttles invitation registrations', function () {
    foreach (range(1, 6) as $i) {
        $this->post(route('invitations.register', "token-{$i}"), []);
    }

    $this->post(route('invitations.register', 'token-7'), [])->assertStatus(429);
});
