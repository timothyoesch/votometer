<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sends owners without 2FA to the security settings', function () {
    $workspace = Workspace::factory()->create();
    $owner = User::factory()->create();
    $workspace->addMember($owner, WorkspaceRole::Owner);

    $this->actingAs($owner)
        ->get(route('workspaces.show', $workspace))
        ->assertRedirect(route('security.edit'));

    $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('security.edit'));
});

it('lets owners with 2FA in', function () {
    $workspace = Workspace::factory()->create();

    $this->actingAs(memberOf($workspace, WorkspaceRole::Owner))
        ->get(route('workspaces.show', $workspace))
        ->assertOk();
});

it('does not require 2FA from editors and viewers', function (WorkspaceRole $role) {
    $workspace = Workspace::factory()->create();
    $user = User::factory()->create();
    $workspace->addMember($user, $role);

    $this->actingAs($user)->get(route('workspaces.show', $workspace))->assertOk();
})->with([WorkspaceRole::Editor, WorkspaceRole::Viewer]);

it('keeps the security settings reachable, so 2FA can be set up', function () {
    $workspace = Workspace::factory()->create();
    $owner = User::factory()->create();
    $workspace->addMember($owner, WorkspaceRole::Owner);

    $this->actingAs($owner)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk();
});

it('requires 2FA from super admins in the admin panel', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->get('/admin')->assertRedirect(route('security.edit'));
});

it('answers JSON requests with 403', function () {
    $workspace = Workspace::factory()->create();
    $owner = User::factory()->create();
    $workspace->addMember($owner, WorkspaceRole::Owner);

    $this->actingAs($owner)
        ->getJson(route('workspaces.show', $workspace))
        ->assertForbidden();
});

it('can be switched off by configuration', function () {
    config(['votometer.require_two_factor' => false]);
    $workspace = Workspace::factory()->create();
    $owner = User::factory()->create();
    $workspace->addMember($owner, WorkspaceRole::Owner);

    $this->actingAs($owner)->get(route('workspaces.show', $workspace))->assertOk();
});
