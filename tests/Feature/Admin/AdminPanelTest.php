<?php

use App\Enums\WorkspaceRole;
use App\Filament\Resources\Activities\Pages\ManageActivities;
use App\Filament\Resources\Organisations\Pages\ManageOrganisations;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Workspaces\Pages\CreateWorkspace;
use App\Filament\Resources\Workspaces\Pages\EditWorkspace;
use App\Filament\Resources\Workspaces\Pages\ListWorkspaces;
use App\Filament\Resources\Workspaces\RelationManagers\MembersRelationManager;
use App\Models\Organisation;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function superAdmin(): User
{
    return User::factory()->superAdmin()->withTwoFactor()->create();
}

describe('access', function () {
    it('sends guests to the app login', function () {
        $this->get('/admin')->assertRedirect(route('login'));
    });

    it('forbids normal users', function () {
        $this->actingAs(User::factory()->withTwoFactor()->create())->get('/admin')->assertForbidden();
    });

    it('lets super admins in', function () {
        $this->actingAs(superAdmin())->get('/admin')->assertOk();
    });

    it('shuts out deactivated super admins', function () {
        $admin = User::factory()->superAdmin()->withTwoFactor()->deactivated()->create();

        $this->actingAs($admin)->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest();
    });

    it('renders every resource list in German without ß', function (string $url) {
        $html = $this->actingAs(superAdmin())->get($url)->assertOk()->getContent();

        expect($html)->not->toContain('ß');
    })->with(['/admin/users', '/admin/organisations', '/admin/workspaces', '/admin/activities', '/admin/users/create']);
});

describe('users', function () {
    beforeEach(fn () => $this->actingAs(superAdmin()));

    it('creates a user and sends a link to set the password', function () {
        Notification::fake();
        $organisation = Organisation::factory()->create();

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Neue Person',
                'email' => 'Neu@Beispiel.ch',
                'organisation_id' => $organisation->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::query()->where('email', 'neu@beispiel.ch')->sole();
        expect($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->organisation_id)->toBe($organisation->id)
            ->and($user->is_super_admin)->toBeFalse();
        Notification::assertSentTo($user, ResetPassword::class);
        expect(Activity::query()->where('event', 'user.created')->where('subject_id', (string) $user->id)->exists())->toBeTrue();
    });

    it('deactivates a user and ends their sessions', function () {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('deactivate')->table($user));

        expect($user->refresh()->isDeactivated())->toBeTrue()
            ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
            ->and(Activity::query()->where('event', 'user.deactivated')->exists())->toBeTrue();
    });

    it('reactivates a user', function () {
        $user = User::factory()->deactivated()->create();

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('reactivate')->table($user));

        expect($user->refresh()->isDeactivated())->toBeFalse();
    });

    it('does not let admins deactivate themselves', function () {
        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('deactivate')->table(auth()->user()));
    });

    it('grants super admin rights with an audit entry', function () {
        $user = User::factory()->create();

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['is_super_admin' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($user->refresh()->is_super_admin)->toBeTrue()
            ->and(Activity::query()->where('event', 'user.super_admin_granted')->exists())->toBeTrue();
    });

    it('does not let admins revoke their own rights', function () {
        $admin = auth()->user();

        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->fillForm(['is_super_admin' => false])
            ->call('save');

        expect($admin->refresh()->is_super_admin)->toBeTrue();
    });
});

describe('organisations and workspaces', function () {
    beforeEach(fn () => $this->actingAs(superAdmin()));

    it('creates an organisation', function () {
        Livewire::test(ManageOrganisations::class)
            ->callAction('create', ['name' => 'Pro Natura', 'kind' => 'ngo'])
            ->assertHasNoFormErrors();

        expect(Organisation::query()->where('name', 'Pro Natura')->exists())->toBeTrue();
    });

    it('creates a workspace with a first owner', function () {
        $owner = User::factory()->create();

        Livewire::test(CreateWorkspace::class)
            ->fillForm(['name' => 'Allianz Luft', 'owner_id' => $owner->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $workspace = Workspace::query()->where('name', 'Allianz Luft')->sole();
        expect($workspace->roleOf($owner))->toBe(WorkspaceRole::Owner);
    });

    it('lists workspaces', function () {
        $workspaces = Workspace::factory()->count(2)->create();

        Livewire::test(ListWorkspaces::class)->assertCanSeeTableRecords($workspaces);
    });

    it('adds members and changes their role', function () {
        $workspace = Workspace::factory()->create();
        $user = User::factory()->create();

        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $workspace, 'pageClass' => EditWorkspace::class])
            ->callAction(TestAction::make('attach')->table(), ['recordId' => $user->id, 'role' => 'viewer']);

        expect($workspace->roleOf($user))->toBe(WorkspaceRole::Viewer);

        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $workspace, 'pageClass' => EditWorkspace::class])
            ->callAction(TestAction::make('changeRole')->table($user), ['role' => 'editor']);

        expect($workspace->roleOf($user))->toBe(WorkspaceRole::Editor);
    });

    it('does not let admins add themselves to a workspace', function () {
        $workspace = Workspace::factory()->create();
        $admin = auth()->user();

        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $workspace, 'pageClass' => EditWorkspace::class])
            ->callAction(TestAction::make('attach')->table(), ['recordId' => $admin->id, 'role' => 'viewer'])
            ->assertHasFormErrors(['recordId']);

        expect($admin->isMemberOf($workspace))->toBeFalse();
    });

    it('keeps at least one owner in the admin panel too', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);

        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $workspace, 'pageClass' => EditWorkspace::class])
            ->callAction(TestAction::make('remove')->table($owner))
            ->assertNotified();

        expect($owner->isMemberOf($workspace))->toBeTrue();
    });

    it('shows the audit log read-only', function () {
        Workspace::factory()->create();
        activity('audit')->event('test.event')->log('test.event');

        Livewire::test(ManageActivities::class)
            ->assertCanSeeTableRecords(Activity::all())
            ->assertActionDoesNotExist('create');
    });
});
