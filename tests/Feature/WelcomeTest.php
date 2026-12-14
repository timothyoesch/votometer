<?php

use App\Models\Affair;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the landing page to visitors without any data from the database', function () {
    $workspace = Workspace::factory()->create(['name' => 'Geheime Allianz']);
    Affair::factory()->create(['workspace_id' => $workspace->id, 'title' => 'Vertrauliches Geschäft']);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Welcome')->where('workspaces', [])->where('currentWorkspace', null)->missing('affairs'))
        ->assertDontSee('Geheime Allianz')
        ->assertDontSee('Vertrauliches Geschäft');
});

it('sends signed-in users to their workspace', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertRedirect(route('dashboard'));
});
