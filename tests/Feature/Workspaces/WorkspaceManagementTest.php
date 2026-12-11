<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

it('lists only the user\'s workspaces', function () {
    $mine = Workspace::factory()->create(['name' => 'Allianz Wasser']);
    $user = memberOf($mine, WorkspaceRole::Viewer);
    Workspace::factory()->create(['name' => 'Allianz Fremd']);

    $this->actingAs($user)
        ->get(route('workspaces.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('workspaces/Index')
            ->has('workspaces', 1)
            ->where('workspaces.0.name', 'Allianz Wasser')
            ->where('workspaces.0.roleLabel', 'Leser*in'));
});

it('creates a workspace with the creator as owner', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('workspaces.store'), ['name' => 'Allianz Velo']);

    $workspace = Workspace::query()->where('name', 'Allianz Velo')->firstOrFail();
    $response->assertRedirect(route('workspaces.show', $workspace));
    expect($workspace->slug)->toBe('allianz-velo')
        ->and($workspace->roleOf($user))->toBe(WorkspaceRole::Owner)
        ->and(Activity::query()->where('event', 'workspace.created')->where('subject_id', $workspace->id)->exists())->toBeTrue();
});

it('gives workspaces with the same name different slugs', function () {
    $a = Workspace::factory()->create(['name' => 'Allianz Velo']);
    $b = Workspace::factory()->create(['name' => 'Allianz Velo']);

    expect($a->slug)->not->toBe($b->slug);
});

it('validates the workspace name', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('workspaces.store'), ['name' => ''])
        ->assertSessionHasErrors('name');
});

it('shows the workspace to every member', function (WorkspaceRole $role) {
    $workspace = Workspace::factory()->create();

    $this->actingAs(memberOf($workspace, $role))
        ->get(route('workspaces.show', $workspace))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('workspaces/Show'));
})->with(WorkspaceRole::cases());

it('lets only owners rename the workspace', function (WorkspaceRole $role, bool $allowed) {
    $workspace = Workspace::factory()->create(['name' => 'Alt']);
    $user = memberOf($workspace, $role);

    $this->actingAs($user)->get(route('workspaces.edit', $workspace))->assertStatus($allowed ? 200 : 403);

    $response = $this->actingAs($user)->patch(route('workspaces.update', $workspace), ['name' => 'Neu']);

    if ($allowed) {
        $response->assertRedirect(route('workspaces.edit', $workspace));
        expect($workspace->refresh()->name)->toBe('Neu')
            ->and($workspace->slug)->not->toBe('neu');
    } else {
        $response->assertForbidden();
        expect($workspace->refresh()->name)->toBe('Alt');
    }
})->with([
    'owner' => [WorkspaceRole::Owner, true],
    'editor' => [WorkspaceRole::Editor, false],
    'viewer' => [WorkspaceRole::Viewer, false],
]);

it('remembers the last opened workspace', function () {
    $workspace = Workspace::factory()->create();
    $user = memberOf($workspace);

    $this->actingAs($user)->get(route('workspaces.show', $workspace));

    expect($user->refresh()->current_workspace_id)->toBe($workspace->id);
});
