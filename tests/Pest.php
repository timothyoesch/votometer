<?php

use App\Agreements\Agreement;
use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Models\AgreementAcceptance;
use App\Models\Circle;
use App\Models\Parliament\Committee;
use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\Person;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

/**
 * A Kommission with one current member, so it decides (D-102).
 */
function kommission(string $abbreviation, ?Council $council, array $data = [], ?string $memberUntil = null): Committee
{
    static $number = 100;
    $committee = Committee::query()->create(['parl_number' => ++$number, 'abbreviation' => $abbreviation, 'name_de' => "Kommission {$abbreviation}", 'council' => $council, ...$data]);
    CommitteeMembership::query()->create([
        'parl_id' => (string) Str::uuid(), 'person_id' => Person::factory()->create()->id, 'committee_id' => $committee->id,
        'function_code' => 1, 'start_date' => '2023-12-04', 'end_date' => $memberUntil,
    ]);

    return $committee;
}

function circleIn(Workspace $workspace, string $name, array $committees = [], array $members = []): Circle
{
    $circle = new Circle(['name' => $name]);
    $circle->workspace_id = $workspace->id;
    $circle->save();
    $circle->committees()->sync(array_map(fn (Committee $c) => $c->id, $committees));
    $circle->members()->attach(array_map(fn (User $u) => $u->id, $members));

    return $circle;
}
