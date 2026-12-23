<?php

use App\Enums\Council;
use App\Enums\VoteKind;
use App\Enums\VoteStatus;
use App\Enums\VoteType;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Parliament\Committee;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\OfficialResultService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Phase 7: an Entscheid is an Abstimmung or an Antrag, with a status (D-101).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00'));
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->member = CouncilMembership::factory()->create(['council' => Council::NR, 'start_date' => '2023-12-04', 'end_date' => null])->person;
    $this->actingAs($this->editor);
});

function antragPayload(array $overrides = []): array
{
    return [
        'council' => 'NR',
        'title' => 'Einzelantrag Rosenwasser',
        'kind' => 'detail',
        'our_position' => 'yes',
        'majority_rule' => 'simple',
        'type' => 'antrag',
        'status' => 'eingereicht',
        'author_person_id' => test()->member->id,
        'submitted_on' => '2026-12-10',
        'text' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Art. 3 streichen.']]]]],
        ...$overrides,
    ];
}

function storeEntscheid(array $payload): TestResponse
{
    return test()->post(route('workspaces.affairs.votes.store', [test()->workspace, test()->affair]), $payload);
}

/** A result to link, without the parliament fixtures. */
function entscheidResult(Vote $vote): Result
{
    $official = OfficialVote::query()->create(['council' => $vote->council, 'source' => 'odata', 'source_id' => 'R-'.$vote->id, 'yes_count' => 100, 'no_count' => 90]);
    $result = new Result(['title' => 'Resultat', 'majority_rule' => 'simple']);
    $result->forceFill(['workspace_id' => $vote->workspace_id, 'affair_id' => $vote->affair_id, 'official_vote_id' => $official->id])->save();

    return $result;
}

function committeeOf(?Council $council): Committee
{
    static $number = 0;

    return Committee::query()->create(['parl_number' => ++$number, 'abbreviation' => 'K'.$number, 'name_de' => "Kommission {$number}", 'council' => $council]);
}

describe('creating', function () {
    it('creates an Antrag with author, date and text', function () {
        storeEntscheid(antragPayload())->assertSessionHasNoErrors()->assertRedirect();

        $vote = Vote::query()->sole();
        expect($vote->type)->toBe(VoteType::Antrag)
            ->and($vote->status)->toBe(VoteStatus::Eingereicht)
            ->and($vote->author->is($this->member))->toBeTrue()
            ->and($vote->submitted_on->toDateString())->toBe('2026-12-10')
            ->and($vote->text_json['type'])->toBe('doc')
            ->and($vote->text_html)->toContain('Art. 3 streichen.')
            ->and(Activity::query()->where('description', 'vote.created')->sole()->properties['type'])->toBe('antrag');
    });

    it('creates a planned Abstimmung without type and status', function () {
        storeEntscheid(['council' => 'NR', 'title' => 'Gesamtabstimmung', 'kind' => 'gesamt', 'our_position' => 'yes', 'majority_rule' => 'simple'])
            ->assertSessionHasNoErrors();

        expect(Vote::query()->sole()->only(['type', 'status']))->toBe(['type' => VoteType::Abstimmung, 'status' => VoteStatus::Geplant]);
    });

    it('only offers the statuses of the type', function () {
        storeEntscheid(antragPayload(['type' => 'abstimmung', 'status' => 'eingereicht']))
            ->assertSessionHasErrors(['status' => __('affairs.votes.errors.status_for_type')]);
        storeEntscheid(antragPayload(['type' => 'abstimmung', 'status' => 'zurueckgezogen']))->assertSessionHasErrors('status');
        storeEntscheid(antragPayload(['type' => 'sonstwas']))->assertSessionHasErrors('type');

        expect(Vote::query()->count())->toBe(0);
    });

    it('drops the Antrag details of an Abstimmung', function () {
        storeEntscheid(antragPayload(['type' => 'abstimmung', 'status' => 'geplant']))->assertSessionHasNoErrors();

        expect(Vote::query()->sole()->only(['author_person_id', 'submitted_on', 'text_json', 'text_html']))
            ->toBe(['author_person_id' => null, 'submitted_on' => null, 'text_json' => null, 'text_html' => null]);
    });

    it('wants an author who sat in the council on the roster day', function () {
        $senator = CouncilMembership::factory()->create(['council' => Council::SR, 'start_date' => '2023-12-04', 'end_date' => null])->person;
        $former = CouncilMembership::factory()->create(['council' => Council::NR, 'start_date' => '2019-12-02', 'end_date' => '2023-12-03'])->person;

        storeEntscheid(antragPayload(['author_person_id' => $senator->id]))
            ->assertSessionHasErrors(['author_person_id' => __('affairs.votes.errors.author_not_member', ['council' => Council::NR->label()])]);
        storeEntscheid(antragPayload(['author_person_id' => $former->id]))->assertSessionHasErrors('author_person_id');
        // On a roster day of the old legislature, the former member was in the council.
        storeEntscheid(antragPayload(['author_person_id' => $former->id, 'roster_date' => '2023-06-01']))->assertSessionHasNoErrors();
        // No author is fine.
        storeEntscheid(antragPayload(['author_person_id' => null]))->assertSessionHasNoErrors();
        storeEntscheid(antragPayload(['author_person_id' => 999999]))->assertSessionHasErrors('author_person_id');
    });

    it('cleans the text and stores an empty one as none', function () {
        storeEntscheid(antragPayload(['text' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Fett', 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => '<script>alert(1)</script>'],
        ]]]]]))->assertSessionHasNoErrors();
        storeEntscheid(antragPayload(['text' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]]]))->assertSessionHasNoErrors();

        [$rich, $empty] = Vote::query()->orderBy('position')->get();
        expect($rich->text_html)->toContain('<strong>Fett</strong>')->not->toContain('<script>')
            ->and($empty->only(['text_json', 'text_html']))->toBe(['text_json' => null, 'text_html' => null]);
    });

    it('refuses a broken text', function () {
        storeEntscheid(antragPayload(['text' => ['type' => 'doc', 'content' => [['type' => 'iframe']]]]))
            ->assertSessionHasErrors(['text' => __('affairs.votes.errors.text_invalid')]);
    });
});

describe('editing', function () {
    it('marks an Antrag as withdrawn and keeps its details', function () {
        storeEntscheid(antragPayload());
        $vote = Vote::query()->sole();

        $this->patch(route('workspaces.affairs.votes.update', [$this->workspace, $this->affair, $vote]), antragPayload(['status' => 'zurueckgezogen']))
            ->assertSessionHasNoErrors();

        expect($vote->refresh()->status)->toBe(VoteStatus::Zurueckgezogen)
            ->and($vote->author_person_id)->toBe($this->member->id)
            ->and($vote->text_html)->toContain('Art. 3 streichen.');
    });

    it('keeps the text when none is sent', function () {
        storeEntscheid(antragPayload());
        $vote = Vote::query()->sole();
        $payload = antragPayload(['title' => 'Neu']);
        unset($payload['text']);

        $this->patch(route('workspaces.affairs.votes.update', [$this->workspace, $this->affair, $vote]), $payload)->assertSessionHasNoErrors();

        expect($vote->refresh()->text_html)->toContain('Art. 3 streichen.');
    });

    it('turns an Antrag into an Abstimmung and drops the details', function () {
        storeEntscheid(antragPayload());
        $vote = Vote::query()->sole();

        $this->patch(route('workspaces.affairs.votes.update', [$this->workspace, $this->affair, $vote]), antragPayload(['type' => 'abstimmung', 'status' => 'geplant']))
            ->assertSessionHasNoErrors();

        expect($vote->refresh()->only(['type', 'author_person_id', 'text_html']))->toBe(['type' => VoteType::Abstimmung, 'author_person_id' => null, 'text_html' => null]);
    });

    it('offers the authors and statuses in the form', function () {
        $vote = Vote::factory()->for_($this->affair)->create();

        $this->get(route('workspaces.affairs.votes.edit', [$this->workspace, $this->affair, $vote]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('options.types', ['abstimmung' => 'Abstimmung', 'antrag' => 'Antrag'])
                ->where('options.statuses.abstimmung', ['geplant' => 'Geplant', 'entschieden' => 'Entschieden'])
                ->has('options.statuses.antrag', 4)
                ->where('options.authors.NR.0.value', (string) $this->member->id)
                ->where('options.authors.SR', []));
    });
});

describe('results', function () {
    it('decides the Entscheid when a result is linked, and reopens it when unlinked', function () {
        storeEntscheid(antragPayload());
        $antrag = Vote::query()->sole();
        $abstimmung = Vote::factory()->for_($this->affair)->create();
        $service = app(OfficialResultService::class);

        foreach ([$antrag, $abstimmung] as $vote) {
            $service->link($vote, entscheidResult($vote), $this->editor);
            expect($vote->refresh()->status)->toBe(VoteStatus::Entschieden);
        }

        $service->unlink($antrag, $this->editor);
        $service->unlink($abstimmung, $this->editor);

        expect($antrag->refresh()->status)->toBe(VoteStatus::Eingereicht)
            ->and($abstimmung->refresh()->status)->toBe(VoteStatus::Geplant);
    });

    it('fixes type and status with a result, but not the Antrag details', function () {
        storeEntscheid(antragPayload());
        $vote = Vote::query()->sole();
        app(OfficialResultService::class)->link($vote, entscheidResult($vote), $this->editor);
        $url = route('workspaces.affairs.votes.update', [$this->workspace, $this->affair, $vote]);
        $decided = antragPayload(['status' => 'entschieden', 'roster_date' => $vote->roster_date->toDateString()]);

        $this->patch($url, [...$decided, 'status' => 'zurueckgezogen'])->assertSessionHasErrors(['status' => __('results.vote_fixed')]);
        $this->patch($url, [...$decided, 'type' => 'abstimmung', 'status' => 'entschieden'])->assertSessionHasErrors('type');

        $this->patch($url, [...$decided, 'submitted_on' => '2026-12-11', 'author_person_id' => null])->assertSessionHasNoErrors();
        expect($vote->refresh()->submitted_on->toDateString())->toBe('2026-12-11')
            ->and($vote->author_person_id)->toBeNull();
    });
});

describe('the model', function () {
    it('keeps its rules', function (array $data, string $message) {
        expect(fn () => Vote::factory()->for_($this->affair)->create($data))->toThrow(LogicException::class, $message);
    })->with([
        'status of another type' => [['status' => VoteStatus::Eingereicht], 'is not allowed for type abstimmung'],
        'author of an Abstimmung' => [['author_person_id' => fn () => Person::factory()->create()->id], 'Only an Antrag'],
    ]);

    it('only lets a Kommission of the same council decide, and no minority or final vote', function () {
        $vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => VoteKind::Detail]);

        $vote->committee_id = committeeOf(Council::SR)->id;
        expect(fn () => $vote->save())->toThrow(LogicException::class, 'council of the Entscheid');

        $vote->committee_id = committeeOf(Council::NR)->id;
        $vote->save();
        expect($vote->refresh()->committee->council)->toBe(Council::NR);

        foreach ([VoteKind::Minderheit, VoteKind::Schluss] as $kind) {
            $vote->kind = $kind;
            expect(fn () => $vote->save())->toThrow(LogicException::class, 'decided by a council');
        }
    });

    it('is decided as soon as it has a result', function () {
        $vote = Vote::factory()->for_($this->affair)->create();
        $vote->result_id = entscheidResult($vote)->id;
        $vote->save();

        expect($vote->refresh()->status)->toBe(VoteStatus::Entschieden);
    });
});

describe('closed Entscheide', function () {
    it('are not the next Entscheid of the affair, nor upcoming on the dashboard', function () {
        $planned = fn (string $title, string $day, array $data = []) => Vote::factory()->for_($this->affair)->create(['title' => $title, 'planned_date' => $day, ...$data]);
        $planned('Entschieden', '2026-12-14', ['status' => VoteStatus::Entschieden]);
        $planned('Zurückgezogen', '2026-12-15', ['type' => VoteType::Antrag, 'status' => VoteStatus::Zurueckgezogen]);
        $planned('Eingereicht', '2026-12-16', ['type' => VoteType::Antrag, 'status' => VoteStatus::Eingereicht]);
        $planned('Geplant', '2026-12-17');

        $this->get(route('workspaces.affairs.index', $this->workspace))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('affairs.data.0.nextVote.title', 'Eingereicht'));
        $this->get(route('workspaces.show', $this->workspace))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('upcomingVotes.0.title', 'Eingereicht')
                ->where('upcomingVotes.1.title', 'Geplant')
                ->count('upcomingVotes', 2));
    });

    it('still show on the affair, with type and status', function () {
        storeEntscheid(antragPayload(['status' => 'zurueckgezogen']));

        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->affair]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('affair.votes.0.type', 'antrag')
                ->where('affair.votes.0.typeLabel', 'Antrag')
                ->where('affair.votes.0.status', 'zurueckgezogen')
                ->where('affair.votes.0.statusLabel', 'Zurückgezogen')
                ->where('affair.votes.0.author.id', $this->member->id)
                ->where('affair.votes.0.submittedOn', '2026-12-10')
                ->where('affair.votes.0.textHtml', fn (string $html) => str_contains($html, 'Art. 3 streichen.')));
    });
});

describe('the migration', function () {
    it('decides the votes with a result and plans the others', function () {
        $migration = require database_path('migrations/2026_12_26_100001_add_type_and_status_to_votes.php');
        $linked = Vote::factory()->for_($this->affair)->create();
        $result = entscheidResult($linked);
        $open = Vote::factory()->for_($this->affair)->create();

        $migration->down();
        expect(Schema::hasColumn('votes', 'status'))->toBeFalse();
        DB::table('votes')->where('id', $linked->id)->update(['result_id' => $result->id]);
        $migration->up();

        expect(DB::table('votes')->where('id', $linked->id)->first(['type', 'status']))->toEqual((object) ['type' => 'abstimmung', 'status' => 'entschieden'])
            ->and(DB::table('votes')->where('id', $open->id)->value('status'))->toBe('geplant');
    });
});
