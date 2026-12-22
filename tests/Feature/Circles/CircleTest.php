<?php

use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Models\Circle;
use App\Models\Parliament\Committee;
use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\Person;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\OwnerJoinedCircle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Kreise for Kommissionsarbeit (D-102).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00'));
    $this->workspace = Workspace::factory()->create(['committee_work' => true]);
    $this->owner = memberOf($this->workspace, WorkspaceRole::Owner);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->sgk = kommission('SGK-N', Council::NR);
    $this->wak = kommission('WAK-S', Council::SR);
    $this->actingAs($this->owner);
});

/** A Kommission with one current member. */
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

function circlesUrl(string $name = 'index', array $extra = []): string
{
    return route("workspaces.circles.{$name}", [test()->workspace, ...$extra]);
}

describe('the setting', function () {
    it('lets owners switch Kommissionsarbeit on and off, audited', function () {
        $workspace = Workspace::factory()->create();
        $owner = memberOf($workspace, WorkspaceRole::Owner);
        $this->actingAs($owner);

        $this->get(route('workspaces.circles.index', $workspace))->assertNotFound();
        $this->get(route('workspaces.edit', $workspace))->assertInertia(fn (AssertableInertia $page) => $page->where('workspace.committeeWork', false));

        $this->patch(route('workspaces.update', $workspace), ['name' => $workspace->name, 'committee_work' => '1'])->assertSessionHasNoErrors();
        expect($workspace->refresh()->committee_work)->toBeTrue();
        $this->get(route('workspaces.circles.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('currentWorkspace.committeeWork', true));

        // Saving the name alone keeps it.
        $this->patch(route('workspaces.update', $workspace), ['name' => 'Neu'])->assertSessionHasNoErrors();
        expect($workspace->refresh()->committee_work)->toBeTrue();

        $this->patch(route('workspaces.update', $workspace), ['name' => 'Neu', 'committee_work' => '0']);
        expect($workspace->refresh()->committee_work)->toBeFalse()
            ->and(Activity::query()->where('description', 'like', 'workspace.committee_work_%')->orderBy('id')->pluck('description')->all())
            ->toBe(['workspace.committee_work_enabled', 'workspace.committee_work_disabled']);
    });

    it('is off by default and only for owners', function () {
        $workspace = Workspace::factory()->create();
        $editor = memberOf($workspace, WorkspaceRole::Editor);

        expect($workspace->refresh()->committee_work)->toBeFalse();
        $this->actingAs($editor)->patch(route('workspaces.update', $workspace), ['name' => 'X', 'committee_work' => '1'])->assertForbidden();
    });

    it('hides the Kreise when switched off, but keeps them', function () {
        circleIn($this->workspace, 'Gesundheit', [$this->sgk], [$this->editor]);
        $this->workspace->update(['committee_work' => false]);

        $this->get(circlesUrl())->assertNotFound();
        expect(Circle::query()->withoutGlobalScopes()->count())->toBe(1);
    });
});

describe('managing Kreise', function () {
    it('creates a Kreis with Kommissionen of both councils', function () {
        $this->post(circlesUrl('store'), ['name' => ' Gesundheit ', 'committees' => [$this->sgk->id, $this->wak->id]])
            ->assertSessionHasNoErrors()->assertRedirect(circlesUrl());

        $circle = Circle::query()->withoutGlobalScopes()->sole();
        expect($circle->name)->toBe('Gesundheit')
            ->and($circle->workspace_id)->toBe($this->workspace->id)
            ->and($circle->committees->pluck('id')->sort()->values()->all())->toBe([$this->sgk->id, $this->wak->id])
            ->and(Activity::query()->where('description', 'circle.created')->sole()->properties['committee_ids'])->toHaveCount(2);
    });

    it('offers only Kommissionen and Subkommissionen that decide', function () {
        $bureau = kommission('Bü-N', Council::NR);
        $presidency = kommission('Präs-S', Council::SR);
        $joint = kommission('GPDel', null);
        $jointSub = kommission('RedK D', null, ['is_subcommittee' => true]);
        $past = kommission('12.008-N', Council::NR, [], memberUntil: '2015-11-29');
        $sub = kommission('SGK-N SUBKO 20.473', Council::NR, ['is_subcommittee' => true, 'main_committee_number' => $this->sgk->parl_number]);
        $orphan = kommission('FK-N S1', Council::NR, ['is_subcommittee' => true, 'main_committee_number' => 999]);

        $this->get(circlesUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('options.committees', fn ($options) => collect($options)->map(fn ($o) => [$o['abbreviation'], $o['parentId']])->all() === [
                ['FK-N S1', null], ['SGK-N', null], ['SGK-N SUBKO 20.473', $this->sgk->id], ['WAK-S', null],
            ]));

        $this->post(circlesUrl('store'), ['name' => 'Cannabis', 'committees' => [$sub->id, $orphan->id]])->assertSessionHasNoErrors();

        foreach ([$bureau, $presidency, $joint, $jointSub, $past] as $committee) {
            $this->post(circlesUrl('store'), ['name' => "K {$committee->id}", 'committees' => [$committee->id]])
                ->assertSessionHasErrors('committees.0');
        }
    });

    it('wants a name that is new in the workspace and at least one Kommission', function () {
        circleIn($this->workspace, 'Gesundheit', [$this->sgk]);
        circleIn(Workspace::factory()->create(), 'Wirtschaft', [$this->wak]);

        $this->post(circlesUrl('store'), ['name' => 'Gesundheit', 'committees' => [$this->sgk->id]])->assertSessionHasErrors('name');
        $this->post(circlesUrl('store'), ['name' => 'Wirtschaft', 'committees' => []])
            ->assertSessionHasErrors(['committees' => __('circles.errors.no_committee')]);
        $this->post(circlesUrl('store'), ['name' => 'Wirtschaft', 'committees' => [$this->wak->id]])->assertSessionHasNoErrors();
    });

    it('renames a Kreis and changes its Kommissionen, audited', function () {
        $circle = circleIn($this->workspace, 'Gesundheit', [$this->sgk]);

        $this->patch(circlesUrl('update', [$circle]), ['name' => 'Gesundheit und Soziales', 'committees' => [$this->wak->id]])->assertSessionHasNoErrors();

        expect($circle->refresh()->name)->toBe('Gesundheit und Soziales')
            ->and($circle->committees->pluck('id')->all())->toBe([$this->wak->id])
            ->and(Activity::query()->where('description', 'circle.committees_changed')->sole()->properties->only(['attached', 'detached'])->all())
            ->toBe(['attached' => [$this->wak->id], 'detached' => [$this->sgk->id]])
            ->and(Activity::query()->where('description', 'circle.renamed')->sole()->properties->keys()->all())->toBe(['via']);
    });

    it('keeps a Subkommission that was disbanded, but adds no new one', function () {
        $sub = kommission('SGK-N SUBKO 20.473', Council::NR, ['is_subcommittee' => true, 'main_committee_number' => $this->sgk->parl_number]);
        $circle = circleIn($this->workspace, 'Gesundheit', [$this->sgk, $sub]);
        $otherPast = kommission('WAK-N SUBKO 23.462', Council::NR, ['is_subcommittee' => true], memberUntil: '2026-06-30');
        // The nightly sync ends the memberships of a disbanded Subkommission.
        $sub->memberships()->update(['end_date' => '2026-12-01']);

        $this->get(circlesUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('circles.0.committees.1.active', false)
            ->where('circles.0.committees.0.active', true)
            ->where('options.committees', fn ($options) => ! collect($options)->contains('id', $sub->id)));

        $this->patch(circlesUrl('update', [$circle]), ['name' => 'Gesundheit', 'committees' => [$this->sgk->id, $sub->id]])->assertSessionHasNoErrors();
        expect($circle->committees()->count())->toBe(2);

        $this->patch(circlesUrl('update', [$circle]), ['name' => 'Gesundheit', 'committees' => [$this->sgk->id, $sub->id, $otherPast->id]])
            ->assertSessionHasErrors('committees.2');
        $this->post(circlesUrl('store'), ['name' => 'Neu', 'committees' => [$sub->id]])->assertSessionHasErrors('committees.0');
    });

    it('deletes a Kreis, audited with IDs only', function () {
        $circle = circleIn($this->workspace, 'Gesundheit', [$this->sgk], [$this->editor]);

        $this->delete(circlesUrl('destroy', [$circle]))->assertRedirect(circlesUrl());

        expect(Circle::query()->withoutGlobalScopes()->count())->toBe(0)
            ->and(Activity::query()->where('description', 'circle.deleted')->sole()->properties['member_ids'])->toBe([$this->editor->id]);
    });

    it('lets only owners manage Kreise', function () {
        $circle = circleIn($this->workspace, 'Gesundheit', [$this->sgk]);
        $this->actingAs($this->editor);

        $this->post(circlesUrl('store'), ['name' => 'X', 'committees' => [$this->sgk->id]])->assertForbidden();
        $this->patch(circlesUrl('update', [$circle]), ['name' => 'X', 'committees' => [$this->sgk->id]])->assertForbidden();
        $this->delete(circlesUrl('destroy', [$circle]))->assertForbidden();
        $this->post(circlesUrl('members.store', [$circle]), ['user_id' => $this->editor->id])->assertForbidden();
    });
});

describe('members', function () {
    it('adds and removes workspace members, audited', function () {
        $circle = circleIn($this->workspace, 'Gesundheit', [$this->sgk]);
        $stranger = User::factory()->create();

        $this->post(circlesUrl('members.store', [$circle]), ['user_id' => $stranger->id])
            ->assertSessionHasErrors(['user_id' => __('circles.errors.not_member')]);
        $this->post(circlesUrl('members.store', [$circle]), ['user_id' => $this->editor->id])->assertSessionHasNoErrors();
        $this->post(circlesUrl('members.store', [$circle]), ['user_id' => $this->editor->id])->assertSessionHasNoErrors();
        expect($circle->members()->pluck('users.id')->all())->toBe([$this->editor->id]);

        $this->delete(circlesUrl('members.destroy', [$circle, $this->editor]))->assertRedirect();
        expect($circle->members()->count())->toBe(0)
            ->and(Activity::query()->where('description', 'like', 'circle.member_%')->orderBy('id')->pluck('description')->all())
            ->toBe(['circle.member_added', 'circle.member_removed']);
    });

    it('shows the status of every member', function () {
        $ready = memberOf($this->workspace, WorkspaceRole::Viewer, []);
        $ready->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
        acceptCommitteeAgreement($ready);
        $agreementOnly = memberOf($this->workspace, WorkspaceRole::Viewer);
        acceptCommitteeAgreement($agreementOnly);
        circleIn($this->workspace, 'Gesundheit', [$this->sgk], [$ready, $agreementOnly, $this->editor]);

        $this->get(circlesUrl())->assertInertia(function (AssertableInertia $page) use ($ready, $agreementOnly) {
            $members = collect($page->toArray()['props']['circles'][0]['members'])->keyBy('id');
            expect($members[$ready->id])->toMatchArray(['agreement' => true, 'twoFactor' => true])
                ->and($members[$agreementOnly->id])->toMatchArray(['agreement' => true, 'twoFactor' => false])
                ->and($members[$this->editor->id])->toMatchArray(['agreement' => false, 'twoFactor' => false]);
        });
    });

    it('shows members only their own Kreise, without the tools', function () {
        circleIn($this->workspace, 'Gesundheit', [$this->sgk], [$this->editor]);
        circleIn($this->workspace, 'Wirtschaft', [$this->wak]);

        $this->actingAs($this->editor)->get(circlesUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('circles', 1)
            ->where('circles.0.name', 'Gesundheit')
            ->where('options', null)
            ->where('can.manage', false)
            ->where('own', ['inCircle' => true, 'agreement' => false, 'twoFactor' => false]));
    });

    it('tells the others, by link only, when an owner adds themselves', function () {
        Notification::fake();
        $other = memberOf($this->workspace, WorkspaceRole::Viewer);
        $circle = circleIn($this->workspace, 'Gesundheit', [$this->sgk], [$this->editor, $other]);

        $this->post(circlesUrl('members.store', [$circle]), ['user_id' => $this->owner->id])->assertSessionHasNoErrors();

        Notification::assertSentTo([$this->editor, $other], OwnerJoinedCircle::class, function (OwnerJoinedCircle $notification) {
            $mail = $notification->toMail($this->editor);
            $text = implode(' ', [$mail->subject, ...$mail->introLines]);

            return $mail->actionUrl === circlesUrl()
                && ! str_contains($text, 'Gesundheit')
                && ! str_contains($text, 'SGK')
                && ! str_contains($text, $this->owner->name)
                && ! str_contains($text, $this->workspace->name);
        });
        Notification::assertNotSentTo($this->owner, OwnerJoinedCircle::class);
    });

    it('tells nobody when an owner adds someone else, or joins an empty Kreis', function () {
        Notification::fake();
        $circle = circleIn($this->workspace, 'Gesundheit', [$this->sgk]);

        $this->post(circlesUrl('members.store', [$circle]), ['user_id' => $this->owner->id]);
        $this->post(circlesUrl('members.store', [$circle]), ['user_id' => $this->editor->id]);

        Notification::assertNothingSent();
    });

    it('removes people from the Kreise when they leave the workspace', function () {
        $circle = circleIn($this->workspace, 'Gesundheit', [$this->sgk], [$this->editor, $this->owner]);
        $elsewhere = circleIn(Workspace::factory()->create(), 'Andere', [$this->sgk], [$this->editor]);

        $this->delete(route('workspaces.members.destroy', [$this->workspace, $this->editor]))->assertRedirect();

        expect($circle->members()->pluck('users.id')->all())->toBe([$this->owner->id])
            ->and($elsewhere->members()->count())->toBe(1);
    });
});

describe('access to Kommission content', function () {
    it('needs the Vereinbarung and two-factor login, for owners too', function () {
        expect($this->owner->hasCommitteeAccess())->toBeFalse(); // 2FA, but no Vereinbarung
        acceptCommitteeAgreement($this->owner);
        expect($this->owner->refresh()->hasCommitteeAccess())->toBeTrue();

        acceptCommitteeAgreement($this->editor);
        expect($this->editor->hasCommitteeAccess())->toBeFalse(); // no 2FA
    });

    it('ignores the switch that turns off the 2FA requirement', function () {
        config(['votometer.require_two_factor' => false]);
        acceptCommitteeAgreement($this->editor);

        expect($this->editor->hasCommitteeAccess())->toBeFalse();
    });

    it('reminds Kreis members on the dashboard of what is missing', function () {
        circleIn($this->workspace, 'Gesundheit', [$this->sgk], [$this->editor, $this->owner]);
        $dashboard = route('workspaces.show', $this->workspace);

        $this->actingAs($this->editor)->get($dashboard)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('committeeAccess', ['agreement' => false, 'twoFactor' => false]));

        acceptCommitteeAgreement($this->owner);
        $this->actingAs($this->owner)->get($dashboard)->assertInertia(fn (AssertableInertia $page) => $page->where('committeeAccess', null));

        // Not in a Kreis: nothing to remind of.
        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))->get($dashboard)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('committeeAccess', null));
    });
});
