<?php

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Our own error pages instead of Laravel's (D-113).

beforeEach(function () {
    Route::middleware('web')->group(function () {
        Route::get('/_test/boom', fn () => throw new RuntimeException('boom'));
        Route::get('/_test/busy', fn () => abort(503));
        Route::post('/_test/form', fn () => throw new TokenMismatchException);
    });
});

it('shows the error page with the right status for pages', function (string $url, int $status) {
    $this->get($url)
        ->assertStatus($status)
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', $status));
})->with([
    'missing page' => ['/gibt-es-nicht', 404],
    'maintenance' => ['/_test/busy', 503],
]);

it('shows it for another workspace and for a forbidden page', function () {
    $viewer = memberOf(Workspace::factory()->create(), WorkspaceRole::Viewer);
    $other = Workspace::factory()->create();
    $this->actingAs($viewer);

    $this->get(route('workspaces.show', $other))->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404));
    $this->get(route('workspaces.data.show', $viewer->workspaces()->first()))
        ->assertStatus(403)
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 403));
});

it('keeps the stack trace for server errors while debugging, and shows the page otherwise', function () {
    config(['app.debug' => true]);
    expect($this->get('/_test/boom')->assertStatus(500)->getContent())->not->toContain('&quot;component&quot;:&quot;Error&quot;');

    config(['app.debug' => false]);
    $this->get('/_test/boom')->assertStatus(500)
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 500));
});

it('answers JSON requests with JSON', function () {
    $this->getJson('/gibt-es-nicht')->assertNotFound()->assertJsonStructure(['message']);
});

it('sends an expired form back with a hint instead of a 419 page', function () {
    $this->from('/einstellungen')->post('/_test/form')
        ->assertRedirect('/einstellungen')
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => __('errors.page_expired')]);
});
