<?php

use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Vote;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('allows commenting on the affair and vote pages', function (WorkspaceRole $role) {
    $workspace = Workspace::factory()->create();
    $user = memberOf($workspace, $role);
    $affair = Affair::factory()->create(['workspace_id' => $workspace->id]);
    $vote = Vote::factory()->for_($affair)->create();

    $this->actingAs($user)->get(route('workspaces.affairs.show', [$workspace, $affair]))
        ->assertInertia(fn ($page) => $page->where('can.comment', true)->has('mentionable'));
    $this->get(route('workspaces.affairs.votes.show', [$workspace, $affair, $vote]))
        ->assertInertia(fn ($page) => $page->where('can.comment', true));
})->with([WorkspaceRole::Owner, WorkspaceRole::Editor, WorkspaceRole::Viewer]);
