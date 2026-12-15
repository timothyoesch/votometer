<?php

use App\Enums\Council;
use App\Models\Affair;
use App\Models\Parliament\OfficialVote;
use App\Models\Result;
use App\Models\Vote;
use App\Models\Workspace;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/*
 * The way from v0.1.2 (votes.official_vote_id) to results, and back.
 */
beforeEach(function () {
    $this->migration = require database_path('migrations/2026_12_15_200001_create_results_table.php');
    $this->migration->down();
    expect(Schema::hasColumn('votes', 'official_vote_id'))->toBeTrue()->and(Schema::hasTable('results'))->toBeFalse();

    $this->affair = Affair::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);
});

function officialVote(string $id, array $data = []): int
{
    return OfficialVote::query()->create(['council' => Council::NR, 'source' => 'odata', 'source_id' => $id, 'yes_count' => 1, 'no_count' => 0, ...$data])->id;
}

function oldVote(Affair $affair, ?int $official, array $data = []): string
{
    $id = Vote::factory()->for_($affair)->create()->id;
    DB::table('votes')->where('id', $id)->update(['official_vote_id' => $official, ...$data]);

    return $id;
}

function migrateResults(Migration $migration): void
{
    $migration->up(); // @phpstan-ignore method.notFound
}

it('turns links into results', function () {
    $official = officialVote('1', ['subject' => 'Eintreten']);
    $linked = oldVote($this->affair, $official, ['majority_rule' => 'absolute_members']);
    $open = oldVote($this->affair, null);
    migrateResults($this->migration);

    $result = Result::query()->withoutGlobalScopes()->sole();
    expect($result->only(['workspace_id', 'affair_id', 'official_vote_id', 'title', 'created_by', 'deleted_at']))->toBe([
        'workspace_id' => $this->affair->workspace_id, 'affair_id' => $this->affair->id, 'official_vote_id' => $official, 'title' => 'Eintreten', 'created_by' => null, 'deleted_at' => null,
    ])
        ->and($result->majority_rule->value)->toBe('absolute_members')
        ->and(DB::table('votes')->where('id', $linked)->value('result_id'))->toBe($result->id)
        ->and(DB::table('votes')->where('id', $open)->value('result_id'))->toBeNull()
        ->and(Schema::hasColumn('votes', 'official_vote_id'))->toBeFalse();
});

it('makes one result for votes that share it, and one per affair', function () {
    $official = officialVote('1');
    $first = oldVote($this->affair, $official, ['title' => 'Zweite', 'created_at' => '2026-02-01']);
    $second = oldVote($this->affair, $official, ['title' => 'Erste', 'created_at' => '2026-01-01']);
    $foreign = Affair::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);
    $other = oldVote($foreign, $official);
    migrateResults($this->migration);

    $of = DB::table('votes')->pluck('result_id', 'id');
    expect(DB::table('results')->count())->toBe(2)
        ->and($of[$first])->toBe($of[$second])->not->toBe($of[$other])
        ->and(DB::table('results')->where('id', $of[$first])->value('title'))->toBe('Erste')
        ->and(DB::table('results')->where('id', $of[$other])->value('workspace_id'))->toBe($foreign->workspace_id);
});

it('keeps results of deleted votes out of sight', function () {
    $shared = officialVote('1');
    oldVote($this->affair, $shared, ['deleted_at' => '2026-03-01', 'created_at' => '2026-01-01']);
    oldVote($this->affair, $shared, ['created_at' => '2026-02-01']);
    $gone = officialVote('2');
    $deleted = oldVote($this->affair, $gone, ['deleted_at' => '2026-03-01']);
    migrateResults($this->migration);

    expect(DB::table('results')->whereNull('deleted_at')->pluck('official_vote_id')->all())->toBe([$shared])
        ->and(DB::table('votes')->whereNull('result_id')->count())->toBe(0)
        ->and(DB::table('votes')->where('id', $deleted)->value('result_id'))->not->toBeNull();
});

it('always finds a title', function (array $official, string $title) {
    oldVote($this->affair, officialVote('1', $official), ['title' => 'Gesamtabstimmung']);
    migrateResults($this->migration);

    expect(DB::table('results')->value('title'))->toBe($title);
})->with([
    'subject' => [['subject' => 'Art. 14b', 'meaning_yes' => 'Antrag der Mehrheit'], 'Art. 14b'],
    'what Ja means' => [['subject' => ' ', 'meaning_yes' => 'Antrag der Mehrheit'], 'Antrag der Mehrheit'],
    'the vote' => [[], 'Gesamtabstimmung'],
    'too long' => [['subject' => str_repeat('ä', 300)], str_repeat('ä', 255)],
]);

it('goes back without losing a link', function () {
    $links = [oldVote($this->affair, officialVote('1')), oldVote($this->affair, officialVote('2'), ['deleted_at' => '2026-03-01']), oldVote($this->affair, null)];
    $before = DB::table('votes')->orderBy('id')->pluck('official_vote_id', 'id')->all();
    migrateResults($this->migration);
    $this->migration->down();

    expect(DB::table('votes')->orderBy('id')->pluck('official_vote_id', 'id')->all())->toBe($before)->toHaveCount(count($links));
    migrateResults($this->migration);
});
