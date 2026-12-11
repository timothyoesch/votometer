<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

it('lists the members for every role, invitations only for inviters', function (WorkspaceRole $role, bool $canInvite, bool $canManage) {
    $workspace = Workspace::factory()->create();
    $user = memberOf($workspace, $role);
    memberOf($workspace, WorkspaceRole::Viewer);

    $this->actingAs($user)
        ->get(route('workspaces.members.index', $workspace))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('workspaces/Members')
            ->has('members', 2)
            ->where('can.invite', $canInvite)
            ->where('can.manage', $canManage));
})->with([
    'owner' => [WorkspaceRole::Owner, true, true],
    'editor' => [WorkspaceRole::Editor, true, false],
    'viewer' => [WorkspaceRole::Viewer, false, false],
]);

it('lets owners change roles', function () {
    $workspace = Workspace::factory()->create();
    $owner = memberOf($workspace, WorkspaceRole::Owner);
    $member = memberOf($workspace, WorkspaceRole::Viewer);

    $this->actingAs($owner)
        ->patch(route('workspaces.members.update', [$workspace, $member]), ['role' => 'editor'])
        ->assertRedirect();

    expect($workspace->roleOf($member))->toBe(WorkspaceRole::Editor)
        ->and(Activity::query()->where('event', 'workspace.member_role_changed')->exists())->toBeTrue();
});

it('does not let editors or viewers change roles', function (WorkspaceRole $role) {
    $workspace = Workspace::factory()->create();
    $user = memberOf($workspace, $role);
    $member = memberOf($workspace, WorkspaceRole::Viewer);

    $this->actingAs($user)
        ->patch(route('workspaces.members.update', [$workspace, $member]), ['role' => 'owner'])
        ->assertForbidden();

    expect($workspace->roleOf($member))->toBe(WorkspaceRole::Viewer);
})->with([WorkspaceRole::Editor, WorkspaceRole::Viewer]);

it('keeps at least one owner when changing roles', function () {
    $workspace = Workspace::factory()->create();
    $owner = memberOf($workspace, WorkspaceRole::Owner);

    $this->actingAs($owner)
        ->patch(route('workspaces.members.update', [$workspace, $owner]), ['role' => 'editor'])
        ->assertSessionHasErrors();

    expect($workspace->roleOf($owner))->toBe(WorkspaceRole::Owner);
});

it('lets an owner step down when another owner exists', function () {
    $workspace = Workspace::factory()->create();
    $owner = memberOf($workspace, WorkspaceRole::Owner);
    memberOf($workspace, WorkspaceRole::Owner);

    $this->actingAs($owner)
        ->patch(route('workspaces.members.update', [$workspace, $owner]), ['role' => 'editor'])
        ->assertSessionHasNoErrors();

    expect($workspace->roleOf($owner))->toBe(WorkspaceRole::Editor);
});

it('lets owners remove members', function () {
    $workspace = Workspace::factory()->create();
    $owner = memberOf($workspace, WorkspaceRole::Owner);
    $member = memberOf($workspace, WorkspaceRole::Editor);
    $member->forceFill(['current_workspace_id' => $workspace->id])->save();

    $this->actingAs($owner)
        ->delete(route('workspaces.members.destroy', [$workspace, $member]))
        ->assertRedirect();

    expect($member->isMemberOf($workspace))->toBeFalse()
        ->and($member->refresh()->current_workspace_id)->toBeNull()
        ->and(Activity::query()->where('event', 'workspace.member_removed')->exists())->toBeTrue();

    // The removed person loses access at once.
    $this->actingAs($member)->get(route('workspaces.show', $workspace))->assertNotFound();
});

it('does not let editors remove other members', function () {
    $workspace = Workspace::factory()->create();
    $editor = memberOf($workspace, WorkspaceRole::Editor);
    $member = memberOf($workspace, WorkspaceRole::Viewer);

    $this->actingAs($editor)
        ->delete(route('workspaces.members.destroy', [$workspace, $member]))
        ->assertForbidden();

    expect($member->isMemberOf($workspace))->toBeTrue();
});

it('lets every member leave', function () {
    $workspace = Workspace::factory()->create();
    memberOf($workspace, WorkspaceRole::Owner);
    $viewer = memberOf($workspace, WorkspaceRole::Viewer);

    $this->actingAs($viewer)
        ->delete(route('workspaces.members.destroy', [$workspace, $viewer]))
        ->assertRedirect(route('dashboard'));

    expect($viewer->isMemberOf($workspace))->toBeFalse()
        ->and(Activity::query()->where('event', 'workspace.member_left')->exists())->toBeTrue();
});

it('does not let the last owner leave', function () {
    $workspace = Workspace::factory()->create();
    $owner = memberOf($workspace, WorkspaceRole::Owner);

    $this->actingAs($owner)
        ->delete(route('workspaces.members.destroy', [$workspace, $owner]))
        ->assertSessionHasErrors();

    expect($owner->isMemberOf($workspace))->toBeTrue();
});

it('does not let the last owner delete their account', function () {
    $workspace = Workspace::factory()->create(['name' => 'Allianz Boden']);
    $owner = memberOf($workspace, WorkspaceRole::Owner);

    $this->actingAs($owner)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors('password');

    expect(User::query()->find($owner->id))->not->toBeNull();
});
