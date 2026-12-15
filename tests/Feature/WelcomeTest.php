<?php

use App\Models\Affair;
use App\Models\InviteLink;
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

it('has a link preview that works without JavaScript', function () {
    $this->get('/')
        ->assertSee('<meta property="og:title" content="'.__('meta.title').'">', false)
        ->assertSee('<meta property="og:image" content="'.url('og-image.png').'">', false)
        ->assertSee('<meta property="og:url" content="'.route('home').'">', false);

    expect(getimagesize(public_path('og-image.png')))->toMatchArray([0 => 1200, 1 => 630, 'mime' => 'image/png']);
});

it('keeps the link preview of an invite link generic', function () {
    $affair = Affair::factory()->create(['title' => 'Vertrauliches Geschäft']);
    InviteLink::factory()->forAffair($affair)->withToken('geheim')->create();

    $html = $this->get(route('join.show', 'geheim'))->assertOk()->getContent();
    preg_match_all('/<meta[^>]+>/', $html, $tags);
    $meta = implode($tags[0]);

    // Some services open og:url instead of the shared link.
    expect($meta)->toContain('og:title')->not->toContain('Vertrauliches')->not->toContain('og:url');
});
