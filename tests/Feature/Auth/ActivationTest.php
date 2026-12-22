<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

// Activation links for accounts that were never used (D-093).

uses(RefreshDatabase::class);

const NEW_PASSWORD = 'ein-langes-Passwort-2026';

function activationTokens(User $user): int
{
    return DB::table('user_activation_tokens')->where('email', $user->email)->count();
}

/**
 * Copies the link in Filament as a super admin and returns it.
 */
function copyActivationLink(User $user): string
{
    test()->actingAs(User::factory()->superAdmin()->withTwoFactor()->create());

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('copyActivationLink')->table($user));

    // Read the way Filament's assertNotified() does.
    app(NotificationMailbox::class)->flush();
    $notifications = new Notifications;
    $notifications->mount();
    $notifications->pullNotifications();
    $body = (string) $notifications->notifications->last()?->getBody();
    preg_match('#data-test="activation-link">([^<]+)<#', $body, $match);
    expect($match)->toHaveKey(1);

    return html_entity_decode($match[1]);
}

function activate(string $url, string $password = NEW_PASSWORD): TestResponse
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return test()->post(route('activation.store'), [
        'token' => basename((string) parse_url($url, PHP_URL_PATH)),
        'email' => $query['email'],
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

describe('the Filament action', function () {
    it('is offered only for accounts never used and not deactivated', function () {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $fresh = User::factory()->notActivated()->create();
        $used = User::factory()->create();
        $blocked = User::factory()->notActivated()->deactivated()->create();

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->assertActionVisible(TestAction::make('copyActivationLink')->table($fresh))
            ->assertActionHidden(TestAction::make('copyActivationLink')->table($used))
            ->assertActionHidden(TestAction::make('copyActivationLink')->table($blocked));

        Livewire::test(EditUser::class, ['record' => $fresh->getRouteKey()])
            ->assertActionVisible('copyActivationLink');
        Livewire::test(EditUser::class, ['record' => $used->getRouteKey()])
            ->assertActionHidden('copyActivationLink');
    });

    it('logs the copy without the token', function () {
        $user = User::factory()->notActivated()->create();

        $url = copyActivationLink($user);

        $entry = Activity::query()->where('event', 'user.activation_link_copied')->sole();
        expect($entry->subject->is($user))->toBeTrue()
            ->and($entry->properties['via'])->toBe('admin')
            ->and(json_encode($entry->properties))->not->toContain(basename((string) parse_url($url, PHP_URL_PATH)))
            ->and(activationTokens($user))->toBe(1);
    });

    it('leaves accounts created by admins unactivated, so the link can be copied', function () {
        Notification::fake();
        $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create());

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Neue Person', 'email' => 'neu@beispiel.ch'])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::query()->where('email', 'neu@beispiel.ch')->sole();
        expect($user->isActivated())->toBeFalse();

        Livewire::test(ListUsers::class)->assertActionVisible(TestAction::make('copyActivationLink')->table($user));
    });
});

describe('the activation page', function () {
    it('shows the form with the address from the link', function () {
        $this->get(route('activation.show', ['token' => 'abc', 'email' => 'neu@beispiel.ch']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Activate')
                ->where('token', 'abc')
                ->where('email', 'neu@beispiel.ch'));
    });

    it('sets the password and activates the account', function () {
        $user = User::factory()->notActivated()->create();
        $url = copyActivationLink($user);
        auth()->logout();

        activate($url)->assertRedirect(route('login'))->assertSessionHasNoErrors();

        $user->refresh();
        expect($user->isActivated())->toBeTrue()
            ->and(password_verify(NEW_PASSWORD, $user->password))->toBeTrue()
            ->and(activationTokens($user))->toBe(0)
            ->and(Activity::query()->where('event', 'user.activated')->sole()->properties['via'])->toBe('activation_link');
    });

    it('refuses the link once the account was used', function () {
        $user = User::factory()->notActivated()->create();
        $url = copyActivationLink($user);
        auth()->logout();
        $user->forceFill(['activated_at' => now()])->save();
        $before = $user->password;

        activate($url)->assertSessionHasErrors('email');

        expect($user->refresh()->password)->toBe($before)
            ->and(activationTokens($user))->toBe(0);
    });

    it('refuses the link for deactivated accounts', function () {
        $user = User::factory()->notActivated()->create();
        $url = copyActivationLink($user);
        auth()->logout();
        $user->forceFill(['deactivated_at' => now()])->save();

        activate($url)->assertSessionHasErrors('email');

        expect($user->refresh()->isActivated())->toBeFalse();
    });

    it('refuses a wrong token', function () {
        $user = User::factory()->notActivated()->create();
        copyActivationLink($user);
        auth()->logout();

        activate(route('activation.show', ['token' => 'falsch', 'email' => $user->email]))->assertSessionHasErrors('email');

        expect($user->refresh()->isActivated())->toBeFalse();
    });

    it('lets the link expire after 7 days', function () {
        $user = User::factory()->notActivated()->create();
        $url = copyActivationLink($user);
        auth()->logout();

        $this->travel(7 * 24 + 1)->hours();

        activate($url)->assertSessionHasErrors('email');
        expect($user->refresh()->isActivated())->toBeFalse();
    });

    it('is not a password reset token', function () {
        $user = User::factory()->notActivated()->create();
        $url = copyActivationLink($user);
        auth()->logout();
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $status = Password::broker()->reset(
            ['email' => $user->email, 'token' => basename((string) parse_url($url, PHP_URL_PATH)), 'password' => NEW_PASSWORD],
            fn () => null,
        );

        expect($status)->toBe(Password::INVALID_TOKEN);
    });
});

describe('first use', function () {
    it('activates the account at the first login and drops open links', function () {
        $user = User::factory()->notActivated()->create();
        Password::broker('activation')->createToken($user);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        expect($user->refresh()->isActivated())->toBeTrue()
            ->and(activationTokens($user))->toBe(0);
    });

    it('activates the account with a password reset', function () {
        $user = User::factory()->notActivated()->create();
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => NEW_PASSWORD,
            'password_confirmation' => NEW_PASSWORD,
        ])->assertSessionHasNoErrors();

        expect($user->refresh()->isActivated())->toBeTrue();
    });
});
