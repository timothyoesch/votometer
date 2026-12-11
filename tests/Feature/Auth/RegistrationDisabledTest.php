<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('has no public registration', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Jemand',
        'email' => 'jemand@beispiel.ch',
        'password' => 'ein-langes-Passwort-2026',
        'password_confirmation' => 'ein-langes-Passwort-2026',
    ])->assertStatus(404);

    $this->assertDatabaseMissing('users', ['email' => 'jemand@beispiel.ch']);
});
