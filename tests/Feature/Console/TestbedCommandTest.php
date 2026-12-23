<?php

use App\Console\Commands\TestbedCommand;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Circle;
use App\Models\Parliament\Committee;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

/*
 * votometer:testbed (D-112): a known starting point for testing by hand.
 */

function testbedUser(string $key): User
{
    return User::query()->where('email', TestbedCommand::email($key))->sole();
}

it('sets up a workspace with one person per role and a Kreis', function () {
    $spk = Committee::query()->create(['parl_number' => 1, 'abbreviation' => 'SPK-N', 'name_de' => 'Staatspolitische Kommission NR']);

    $this->artisan('votometer:testbed', ['--force' => true])->assertSuccessful();

    $workspace = Workspace::query()->where('name', 'Testumgebung')->sole();
    expect($workspace->committee_work)->toBeTrue()
        ->and($workspace->roleOf(testbedUser('anna')))->toBe(WorkspaceRole::Owner)
        ->and($workspace->roleOf(testbedUser('otto')))->toBe(WorkspaceRole::Owner)
        ->and($workspace->roleOf(testbedUser('kim')))->toBe(WorkspaceRole::Editor)
        ->and($workspace->roleOf(testbedUser('eva')))->toBe(WorkspaceRole::Editor)
        ->and($workspace->roleOf(testbedUser('lea')))->toBe(WorkspaceRole::Viewer)
        ->and($workspace->roleOf(testbedUser('admin')))->toBeNull()
        ->and(testbedUser('admin')->is_super_admin)->toBeTrue()
        ->and(testbedUser('eva')->two_factor_confirmed_at)->toBeNull();

    $circle = Circle::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->sole();
    expect($circle->committees->pluck('id')->all())->toBe([$spk->id])
        ->and($circle->members->pluck('email')->all())->toBe([TestbedCommand::email('kim')]);
});

it('signs in with the password and a code from the known secret', function () {
    $this->artisan('votometer:testbed', ['--force' => true])->assertSuccessful();
    $anna = testbedUser('anna');

    $this->post(route('login'), ['email' => $anna->email, 'password' => TestbedCommand::PASSWORD])
        ->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['code' => (new Google2FA)->getCurrentOtp(TestbedCommand::totpSecret('anna'))]);
    $this->assertAuthenticatedAs($anna);

    auth()->logout();
    $this->post(route('login'), ['email' => $anna->email, 'password' => TestbedCommand::PASSWORD]);
    $this->post(route('two-factor.login.store'), ['recovery_code' => TestbedCommand::recoveryCode('anna')]);
    $this->assertAuthenticatedAs($anna);
});

it('starts over: what the test users made is gone, other workspaces stay', function () {
    $this->artisan('votometer:testbed', ['--force' => true])->assertSuccessful();
    $first = Workspace::query()->where('name', 'Testumgebung')->sole();
    Affair::factory()->create(['workspace_id' => $first->id]);
    $own = Workspace::factory()->create(['name' => 'Wegwerf', 'created_by' => testbedUser('eva')->id]);
    $other = Workspace::factory()->create(['name' => 'Echt']);
    testbedUser('lea')->forceFill(['password' => 'changed', 'two_factor_secret' => null])->save();

    $this->artisan('votometer:testbed', ['--force' => true])->assertSuccessful();

    expect(Workspace::query()->whereKey([$first->id, $own->id])->exists())->toBeFalse()
        ->and(Workspace::query()->whereKey($other->id)->exists())->toBeTrue()
        ->and(Workspace::query()->where('name', 'Testumgebung')->count())->toBe(1)
        ->and(Affair::withTrashed()->withoutGlobalScopes()->count())->toBe(0)
        ->and(User::query()->where('email', 'like', '%@votometer.test')->count())->toBe(6)
        ->and(Hash::check(TestbedCommand::PASSWORD, testbedUser('lea')->password))->toBeTrue()
        // Same secret on every run: an authenticator app keeps working.
        ->and(Fortify::currentEncrypter()->decrypt(testbedUser('anna')->two_factor_secret))->toBe(TestbedCommand::totpSecret('anna'));
});

it('prints the current codes', function () {
    $this->artisan('votometer:testbed', ['--force' => true]);

    $this->artisan('votometer:testbed', ['--codes' => true])
        ->expectsOutputToContain((new Google2FA)->getCurrentOtp(TestbedCommand::totpSecret('kim')))
        ->assertSuccessful();
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('votometer:testbed', ['--force' => true])->assertFailed();
    expect(Workspace::query()->count())->toBe(0);
});
