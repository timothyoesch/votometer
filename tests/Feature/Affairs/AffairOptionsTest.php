<?php

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Affairs\AffairController;
use App\Models\Affair;
use App\Models\Parliament\Person;
use App\Models\Workspace;
use App\Support\TextSearch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00'));
    $this->workspace = Workspace::factory()->create();
    $this->viewer = memberOf($this->workspace, WorkspaceRole::Viewer);
});

function optionAffair(Workspace $workspace, string $title, ?string $number = null, string $updated = '2026-12-01'): Affair
{
    $affair = Affair::factory()->create(['workspace_id' => $workspace->id, 'title' => $title, 'short_number' => $number]);
    $affair->forceFill(['updated_at' => CarbonImmutable::parse($updated)])->saveQuietly();

    return $affair;
}

function affairOptions(string $query = ''): array
{
    return test()->actingAs(test()->viewer)
        ->getJson(route('workspaces.affairs.options', ['workspace' => test()->workspace, 'q' => $query]))
        ->assertOk()
        ->json('options');
}

it('lists the most recently changed affairs without a query', function () {
    optionAffair($this->workspace, 'Alt', '19.001', '2026-01-01');
    $new = optionAffair($this->workspace, 'Neu', '25.059', '2026-12-20');

    $options = affairOptions();

    expect($options[0])->toBe(['value' => $new->id, 'label' => '25.059 Neu'])
        ->and(array_column($options, 'label'))->toBe(['25.059 Neu', '19.001 Alt']);
});

it('searches title and number without regard to case and accents', function (string $query, array $expected) {
    optionAffair($this->workspace, 'Steuerabzug für Zürcher Familien', '21.426');
    optionAffair($this->workspace, 'Sécurité de l’approvisionnement', '25.059');
    optionAffair($this->workspace, 'Ohne Nummer');

    expect(array_column(affairOptions($query), 'label'))->toEqualCanonicalizing($expected);
})->with([
    'number' => ['21.4', ['21.426 Steuerabzug für Zürcher Familien']],
    'without umlaut' => ['zurcher', ['21.426 Steuerabzug für Zürcher Familien']],
    'umlaut spelled out' => ['zuercher fam', ['21.426 Steuerabzug für Zürcher Familien']],
    'with umlaut' => ['FÜR', ['21.426 Steuerabzug für Zürcher Familien']],
    'without accent' => ['securite', ['25.059 Sécurité de l’approvisionnement']],
    'no number' => ['ohne', ['Ohne Nummer']],
    'two words, one missing' => ['steuer bern', []],
    'like characters are literal' => ['%', []],
]);

it('returns at most twenty affairs', function () {
    foreach (range(1, AffairController::OPTIONS + 5) as $i) {
        optionAffair($this->workspace, "Geschäft {$i}");
    }

    expect(affairOptions('geschäft'))->toHaveCount(AffairController::OPTIONS);
});

it('never lists affairs of another workspace', function () {
    optionAffair(Workspace::factory()->create(), 'Fremdes Geschäft', '24.100');

    expect(affairOptions())->toBe([])
        ->and(affairOptions('fremd'))->toBe([]);
});

it('validates the query', function () {
    $this->actingAs($this->viewer)
        ->getJson(route('workspaces.affairs.options', ['workspace' => $this->workspace, 'q' => str_repeat('x', 101)]))
        ->assertUnprocessable();
});

it('gives the person page the newest affairs, as options', function () {
    $affair = optionAffair($this->workspace, 'Neu', '25.059');
    $person = Person::factory()->create();

    $this->actingAs($this->viewer)
        ->get(route('workspaces.people.show', [$this->workspace, $person]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('affairs', [['value' => $affair->id, 'label' => '25.059 Neu']]));
});

it('folds words like the browser', function () {
    expect(TextSearch::words('  Zürich  GENÈVE '))->toBe(['zurich', 'geneve'])
        ->and(TextSearch::words('a b c d e f g'))->toHaveCount(5);
});
