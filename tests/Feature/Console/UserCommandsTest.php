<?php

use App\Models\Organisation;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

const STRONG_PASSWORD = 'Ein-langes-Passwort-2026!';

it('creates a super admin with an interactively entered password', function () {
    $this->artisan('votometer:user:create', ['--super-admin' => true, '--organisation' => 'Pro Natura'])
        ->expectsQuestion(__('commands.user.name'), 'Erste Admin')
        ->expectsQuestion(__('commands.user.email'), 'Admin@Beispiel.ch')
        ->expectsQuestion(__('commands.user.password'), STRONG_PASSWORD)
        ->expectsQuestion(__('commands.user.password_confirmation'), STRONG_PASSWORD)
        ->assertSuccessful();

    $user = User::query()->where('email', 'admin@beispiel.ch')->sole();
    expect($user->is_super_admin)->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check(STRONG_PASSWORD, $user->password))->toBeTrue()
        ->and($user->organisation?->name)->toBe('Pro Natura')
        ->and(Activity::query()->where('event', 'user.created')->sole()->properties['via'])->toBe('cli');
});

it('asks again when the passwords do not match', function () {
    $this->artisan('votometer:user:create', ['--name' => 'Person', '--email' => 'p@beispiel.ch'])
        ->expectsQuestion(__('commands.user.password'), STRONG_PASSWORD)
        ->expectsQuestion(__('commands.user.password_confirmation'), 'anders')
        ->expectsQuestion(__('commands.user.password'), STRONG_PASSWORD)
        ->expectsQuestion(__('commands.user.password_confirmation'), STRONG_PASSWORD)
        ->assertSuccessful();

    expect(User::query()->where('email', 'p@beispiel.ch')->exists())->toBeTrue();
});

it('gives up after three failed password attempts', function () {
    $command = $this->artisan('votometer:user:create', ['--name' => 'Person', '--email' => 'p@beispiel.ch']);

    foreach (range(1, 3) as $attempt) {
        $command->expectsQuestion(__('commands.user.password'), 'kurz')
            ->expectsQuestion(__('commands.user.password_confirmation'), 'kurz');
    }

    $command->assertFailed();
    expect(User::query()->count())->toBe(0);
});

it('never takes a password from options or the environment', function () {
    $this->artisan('votometer:user:create', [
        '--name' => 'Person',
        '--email' => 'p@beispiel.ch',
        '--no-interaction' => true,
    ])->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('sends a link to set the password instead', function () {
    Notification::fake();

    $this->artisan('votometer:user:create', [
        '--name' => 'Person',
        '--email' => 'p@beispiel.ch',
        '--send-reset-link' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    Notification::assertSentTo(User::query()->sole(), ResetPassword::class);
});

it('rejects a duplicate e-mail address', function () {
    User::factory()->create(['email' => 'p@beispiel.ch']);

    $this->artisan('votometer:user:create', [
        '--name' => 'Person',
        '--email' => 'P@beispiel.ch',
        '--send-reset-link' => true,
    ])->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('reuses an existing organisation', function () {
    Notification::fake();
    Organisation::factory()->create(['name' => 'Pro Natura']);

    $this->artisan('votometer:user:create', [
        '--name' => 'Person',
        '--email' => 'p@beispiel.ch',
        '--organisation' => 'Pro Natura',
        '--send-reset-link' => true,
    ])->assertSuccessful();

    expect(Organisation::query()->count())->toBe(1);
});

it('grants and revokes super admin rights', function () {
    $user = User::factory()->create(['email' => 'p@beispiel.ch']);

    $this->artisan('votometer:user:super-admin', ['email' => 'P@Beispiel.ch'])->assertSuccessful();
    expect($user->refresh()->is_super_admin)->toBeTrue();

    $this->artisan('votometer:user:super-admin', ['email' => 'p@beispiel.ch', '--revoke' => true])
        ->expectsOutputToContain(__('commands.user.no_super_admin_left'))
        ->assertSuccessful();
    expect($user->refresh()->is_super_admin)->toBeFalse()
        ->and(Activity::query()->where('event', 'user.super_admin_revoked')->exists())->toBeTrue();
});

it('fails for an unknown user', function () {
    $this->artisan('votometer:user:super-admin', ['email' => 'niemand@beispiel.ch'])->assertFailed();
});
