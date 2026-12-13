<?php

use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Label;
use App\Models\Parliament\BusinessType;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\Topic;
use App\Models\Vote;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00'));
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->umwelt = Topic::query()->create(['parl_tag_id' => 52, 'name_de' => 'Umwelt']);
    $this->finanzen = Topic::query()->create(['parl_tag_id' => 24, 'name_de' => 'Finanzwesen']);
    $this->motion = BusinessType::query()->create(['parl_id' => 5, 'name_de' => 'Motion', 'abbreviation_de' => 'Mo.']);
});

function affairIn(Workspace $workspace, array $attributes = []): Affair
{
    return Affair::factory()->create(['workspace_id' => $workspace->id, ...$attributes]);
}

it('creates an affair by hand', function () {
    $label = Label::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->editor)
        ->post(route('workspaces.affairs.store', $this->workspace), [
            'title' => 'Kantonale Tierschutzinitiative',
            'business_type_id' => $this->motion->id,
            'status' => 'Eingereicht',
            'submission_date' => '2026-12-01',
            'summary' => 'Noch nicht in Curia Vista.',
            'topics' => [$this->umwelt->id],
            'labels' => [$label->id],
        ])
        ->assertSessionHasNoErrors();

    $affair = Affair::query()->sole();
    expect($affair->isImported())->toBeFalse()
        ->and($affair->created_by)->toBe($this->editor->id)
        ->and($affair->topics->pluck('id')->all())->toBe([$this->umwelt->id])
        ->and($affair->labels->pluck('id')->all())->toBe([$label->id])
        ->and(Activity::query()->where('event', 'affair.created')->exists())->toBeTrue();
});

it('rejects labels of another workspace', function () {
    $foreign = Label::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);

    $this->actingAs($this->editor)
        ->post(route('workspaces.affairs.store', $this->workspace), ['title' => 'X', 'labels' => [$foreign->id]])
        ->assertSessionHasErrors('labels.0');
});

it('lets editors but not viewers change affairs', function (WorkspaceRole $role, bool $allowed) {
    $affair = affairIn($this->workspace, ['title' => 'Alt']);
    $this->actingAs(memberOf($this->workspace, $role));

    $this->get(route('workspaces.affairs.show', [$this->workspace, $affair]))->assertOk();
    $response = $this->patch(route('workspaces.affairs.update', [$this->workspace, $affair]), ['title' => 'Neu']);

    $allowed ? $response->assertRedirect() : $response->assertForbidden();
    expect($affair->refresh()->title)->toBe($allowed ? 'Neu' : 'Alt');
})->with([
    'owner' => [WorkspaceRole::Owner, true],
    'editor' => [WorkspaceRole::Editor, true],
    'viewer' => [WorkspaceRole::Viewer, false],
]);

it('keeps official fields of imported affairs read-only', function () {
    $affair = affairIn($this->workspace, ['title' => 'Offizieller Titel']);
    $affair->official_affair_id = OfficialAffair::query()->create([
        'parl_business_id' => 20210426, 'short_number' => '21.426', 'title_de' => 'Offizieller Titel',
    ])->id;
    $affair->save();
    $affair->topics()->sync([$this->umwelt->id]);

    $this->actingAs($this->editor)->patch(route('workspaces.affairs.update', [$this->workspace, $affair]), [
        'title' => 'Geändert',
        'summary' => 'Unsere Notiz',
        'topics' => [$this->finanzen->id],
    ])->assertSessionHasNoErrors();

    $affair->refresh();
    expect($affair->title)->toBe('Offizieller Titel')
        ->and($affair->summary)->toBe('Unsere Notiz')
        ->and($affair->topics->pluck('id')->all())->toBe([$this->umwelt->id]);
});

it('deletes affairs softly and logs it', function () {
    $affair = affairIn($this->workspace);

    $this->actingAs($this->editor)
        ->delete(route('workspaces.affairs.destroy', [$this->workspace, $affair]))
        ->assertRedirect(route('workspaces.affairs.index', $this->workspace));

    expect(Affair::query()->count())->toBe(0)
        ->and(Affair::withTrashed()->count())->toBe(1)
        ->and(Activity::query()->where('event', 'affair.deleted')->exists())->toBeTrue();
    $this->get(route('workspaces.affairs.show', [$this->workspace, $affair]))->assertNotFound();
});

describe('list and filters', function () {
    beforeEach(function () {
        $this->a = affairIn($this->workspace, ['title' => 'Tierversuche reduzieren', 'status' => 'Eingereicht', 'business_type_id' => $this->motion->id]);
        $this->a->topics()->sync([$this->umwelt->id]);
        $this->label = Label::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Tierschutz']);
        $this->a->labels()->sync([$this->label->id]);
        Vote::factory()->for_($this->a)->create(['council' => Council::SR, 'planned_date' => '2026-12-15', 'title' => 'Gesamtabstimmung SR']);

        $this->b = affairIn($this->workspace, ['title' => 'Budget 2027', 'status' => 'Erledigt']);
        $this->b->topics()->sync([$this->finanzen->id]);

        affairIn(Workspace::factory()->create(), ['title' => 'Fremdes Geschäft']);
        $this->actingAs($this->editor);
    });

    function listed(array $query = []): array
    {
        $titles = [];
        test()->get(route('workspaces.affairs.index', [test()->workspace, ...$query]))
            ->assertOk()
            ->assertInertia(function ($page) use (&$titles) {
                $titles = collect($page->toArray()['props']['affairs']['data'])->pluck('title')->sort()->values()->all();
            });

        return $titles;
    }

    it('lists only the workspace\'s affairs', function () {
        expect(listed())->toBe(['Budget 2027', 'Tierversuche reduzieren']);
    });

    it('filters by topic, label, type, status, council and text', function (string $key, Closure $value, array $expected) {
        expect(listed([$key => $value()]))->toBe($expected);
    })->with([
        'topic' => ['topic', fn () => test()->finanzen->id, ['Budget 2027']],
        'label' => ['label', fn () => test()->label->id, ['Tierversuche reduzieren']],
        'type' => ['type', fn () => test()->motion->id, ['Tierversuche reduzieren']],
        'status' => ['status', fn () => 'Erledigt', ['Budget 2027']],
        'council' => ['council', fn () => 'SR', ['Tierversuche reduzieren']],
        'text' => ['q', fn () => 'budget', ['Budget 2027']],
    ]);

    it('shows the next planned vote', function () {
        $this->get(route('workspaces.affairs.index', $this->workspace))
            ->assertInertia(function ($page) {
                $items = collect($page->toArray()['props']['affairs']['data'])->keyBy('title');

                expect($items['Tierversuche reduzieren']['nextVote'])->toMatchArray([
                    'title' => 'Gesamtabstimmung SR', 'council' => 'SR', 'plannedDate' => '2026-12-15',
                ])->and($items['Budget 2027']['nextVote'])->toBeNull();
            });
    });
});
