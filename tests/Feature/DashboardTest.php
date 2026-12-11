<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sends guests to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

it('sends users without a workspace to the workspace list', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('workspaces.index'));
});

it('opens the last used workspace', function () {
    $user = User::factory()->create();
    Workspace::factory()->create(['name' => 'A'])->addMember($user, WorkspaceRole::Editor);
    $last = Workspace::factory()->create(['name' => 'B']);
    $last->addMember($user, WorkspaceRole::Viewer);

    $this->actingAs($user)->get(route('workspaces.show', $last))->assertOk();

    $this->actingAs($user->refresh())
        ->get(route('dashboard'))
        ->assertRedirect(route('workspaces.show', $last));
});

it('ignores a remembered workspace the user has left', function () {
    $user = User::factory()->create();
    $left = Workspace::factory()->create();
    $user->forceFill(['current_workspace_id' => $left->id])->save();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('workspaces.index'));
});
