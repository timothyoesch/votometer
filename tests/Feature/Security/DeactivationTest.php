<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('blocks the login of deactivated users', function () {
    $user = User::factory()->deactivated()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.deactivated')]);

    $this->assertGuest();
});

it('does not reveal deactivation with a wrong password', function () {
    $user = User::factory()->deactivated()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'falsch'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
});

it('matches the e-mail address case-insensitively', function () {
    $user = User::factory()->create(['email' => 'Person@Beispiel.ch']);

    $this->post(route('login.store'), ['email' => 'person@beispiel.ch', 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

it('ends a running session once the user is deactivated', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('workspaces.index'))->assertOk();

    $user->forceFill(['deactivated_at' => now()])->save();

    $this->actingAs($user->refresh())
        ->get(route('workspaces.index'))
        ->assertRedirect(route('login'));
    $this->assertGuest();
});
