<?php

use App\Agreements\Agreement;
use App\Enums\WorkspaceRole;
use App\Models\AgreementAcceptance;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * A user with the given role in the workspace. Owners get confirmed 2FA,
 * because the app requires it for them.
 */
function memberOf(Workspace $workspace, WorkspaceRole $role = WorkspaceRole::Editor, array $attributes = []): User
{
    $factory = User::factory();

    if ($role === WorkspaceRole::Owner) {
        $factory = $factory->withTwoFactor();
    }

    $user = $factory->create($attributes);
    $workspace->addMember($user, $role);

    return $user;
}

/**
 * The user has accepted the current Kommissions-Vereinbarung (D-102).
 */
function acceptCommitteeAgreement(User $user): void
{
    AgreementAcceptance::query()->create([
        'user_id' => $user->id,
        'agreement' => Agreement::Committee,
        'version' => Agreement::Committee->version(),
        'accepted_at' => now(),
    ]);
}
