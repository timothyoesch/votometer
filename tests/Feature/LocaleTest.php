<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders pages in Swiss German', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<html lang="de-CH"', escape: false);
});

it('returns German validation messages', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'falsches-passwort',
    ])->assertSessionHasErrors([
        'email' => 'Diese Zugangsdaten stimmen nicht mit unseren Daten überein.',
    ]);
});

it('formats dates the Swiss way', function () {
    $date = now()->setDate(2026, 12, 11);

    expect($date->diffForHumans($date->addDays(2)))->toBe('2 Tage zuvor')
        ->and($date->isoFormat('L'))->toBe('11.12.2026');
});
