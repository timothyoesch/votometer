<?php

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Jobs\Parliament\SyncPortraitsJob;
use App\Jobs\Parliament\SyncTopicsJob;
use App\Models\Parliament\BusinessType;
use App\Models\Parliament\Person;
use App\Models\Parliament\Topic;
use App\Models\SyncRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeParliament;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 03:00'));
    Storage::fake('local');
});

it('syncs the 28 topics and the business types in German and French', function () {
    FakeParliament::make()->fake();

    SyncTopicsJob::dispatchSync();

    expect(Topic::query()->count())->toBe(28)
        ->and(Topic::query()->whereNull('name_fr')->count())->toBe(0)
        ->and(Topic::query()->where('parl_tag_id', 52)->value('name_de'))->toBe('Umwelt')
        ->and(Topic::query()->where('parl_tag_id', 52)->value('name_fr'))->toBe('Environnement')
        ->and(BusinessType::query()->where('parl_id', 5)->first()?->only('name_de', 'abbreviation_de'))
        ->toBe(['name_de' => 'Motion', 'abbreviation_de' => 'Mo.'])
        ->and(SyncRun::latestOf(SyncType::Topics)->status)->toBe(SyncStatus::Succeeded);

    // Idempotent.
    SyncTopicsJob::dispatchSync();
    expect(Topic::query()->count())->toBe(28);
});

describe('portraits', function () {
    beforeEach(function () {
        FakeParliament::make()->fake();
        SyncParliamentMembersJob::dispatchSync();
    });

    it('downloads portraits of current and recent members into private storage', function () {
        SyncPortraitsJob::dispatchSync();

        $run = SyncRun::latestOf(SyncType::Portraits);
        $christ = Person::query()->where('person_number', 4252)->sole();

        expect($run->status)->toBe(SyncStatus::Succeeded)
            ->and($run->stats['downloaded'])->toBe($run->stats['candidates'])
            ->and($run->stats['candidates'])->toBeGreaterThanOrEqual(245)
            ->and($christ->portrait_path)->toBe("portraits/{$christ->person_id_code}.jpg");
        Storage::disk('local')->assertExists($christ->portrait_path);
        Http::assertSent(fn (Request $r) => $r->url() === "https://www.parlament.ch/sitecollectionimages/profil/portrait-260/{$christ->person_id_code}.jpg");
    });

    it('skips fresh portraits unless forced', function () {
        SyncPortraitsJob::dispatchSync();
        SyncPortraitsJob::dispatchSync();

        $second = SyncRun::latestOf(SyncType::Portraits);
        expect($second->stats['downloaded'])->toBe(0)->and($second->stats['skipped_fresh'])->toBe($second->stats['candidates']);

        SyncPortraitsJob::dispatchSync(null, true);
        expect(SyncRun::latestOf(SyncType::Portraits)->stats['downloaded'])->toBe($second->stats['candidates']);
    });

    it('records missing portraits and fails on broken downloads', function () {
        $christ = Person::query()->where('person_number', 4252)->sole();
        FakeParliament::make()->portraits(fn (string $url) => str_ends_with($url, "/{$christ->person_id_code}.jpg")
            ? Http::response('', 404)
            : Http::response('<html>oops</html>', 200, ['Content-Type' => 'text/html']))->fake();

        SyncPortraitsJob::dispatchSync();
        $run = SyncRun::latestOf(SyncType::Portraits);

        expect($run->status)->toBe(SyncStatus::Failed)
            ->and($run->stats['missing'])->toBe(1)
            ->and($run->stats['failed'])->toBe($run->stats['candidates'] - 1)
            ->and($christ->refresh()->portrait_path)->toBeNull();
    });

    it('serves portraits to signed-in users only, with the credit target known', function () {
        SyncPortraitsJob::dispatchSync();
        $christ = Person::query()->where('person_number', 4252)->sole();

        $this->get(route('portraits.show', $christ))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('portraits.show', $christ))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'max-age=604800, private');

        expect($christ->portrait_source_url)->toBe("https://www.parlament.ch/sitecollectionimages/profil/portrait-260/{$christ->person_id_code}.jpg");
    });

    it('answers 404 for a person without portrait', function () {
        $person = Person::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('portraits.show', $person))->assertNotFound();
    });
});
