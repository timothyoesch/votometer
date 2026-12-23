<?php

use App\Enums\WorkspaceRole;
use App\Jobs\Parliament\SyncAffairsJob;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialChange;
use App\Models\Public\Subscription;
use App\Models\Workspace;
use App\Notifications\Public\AffairChanged;
use App\Notifications\Public\SubscriptionConfirmation;
use App\Parliament\Import\OfficialAffairImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Tests\Support\FakeParliament;

uses(RefreshDatabase::class);

/*
 * Public pages and subscriptions (D-109): official data only, any Geschäft,
 * loaded on demand; nothing from workspaces.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 10:00'));
    $this->parliament = FakeParliament::make()->withFormerMembers()->fake()->syncMembers();
});

function pbProps(string $url): array
{
    return test()->get($url)->assertOk()->viewData('page')['props'];
}

describe('Geschäft pages', function () {
    it('loads any Geschäft on demand, with its results', function () {
        expect(OfficialAffair::query()->where('short_number', '21.426')->exists())->toBeFalse();

        $props = pbProps('/geschaeft/21.426');

        expect($props['state'])->toBe('ready')
            ->and($props['affair']['title'])->toBe(OfficialAffair::query()->where('short_number', '21.426')->sole()->title_de)
            ->and($props['affair']['verlauf'])->not->toBeEmpty()
            ->and(collect($props['results'])->pluck('key')->all())->toBe(['nr-33896'])
            ->and($props['results'][0]['url'])->toEndWith('/geschaeft/21.426/resultat/nr-33896');
    });

    it('says when a Geschäft does not exist', function () {
        $this->get('/geschaeft/99.999')->assertNotFound()
            ->assertInertia(fn ($page) => $page->component('public/Affair')->where('state', 'missing'));
    });

    it('shows nothing a workspace knows about it', function () {
        $official = app(OfficialAffairImporter::class)->import('21.426');
        $workspace = Workspace::factory()->create(['name' => 'GEHEIMER ARBEITSBEREICH']);
        $member = memberOf($workspace, WorkspaceRole::Editor);
        $affair = Affair::factory()->create(['workspace_id' => $workspace->id, 'official_affair_id' => $official->id, 'title' => 'GEHEIMER TITEL', 'short_number' => '21.426']);
        $comment = new Comment(['affair_id' => $affair->id, 'commentable_type' => 'affair', 'commentable_id' => $affair->id, 'kind' => 'note', 'body_json' => ['type' => 'doc'], 'body_html' => '<p>GEHEIM</p>', 'body_text' => 'GEHEIM']);
        $comment->workspace_id = $workspace->id;
        $comment->setActor('author', $member);
        $comment->save();

        $html = $this->get('/geschaeft/21.426')->assertOk()->getContent();

        expect($html)->not->toContain('GEHEIM')
            ->not->toContain($workspace->slug)
            ->not->toContain($affair->id)
            // Search engines get a title and a description.
            ->toContain('<meta name="description"')
            ->toContain('<link rel="canonical" href="'.url('/geschaeft/21.426').'"');
    });

    it('brings the workspace copies up to date when it loads a Geschäft anew (D-113)', function () {
        $official = app(OfficialAffairImporter::class)->import('21.426');
        $official->forceFill(['synced_at' => now()->subDays(3)])->save();
        $workspace = Workspace::factory()->create();
        $affair = Affair::factory()->create(['workspace_id' => $workspace->id, 'official_affair_id' => $official->id, 'short_number' => '21.426', 'status' => $official->status]);
        $this->parliament->transform('Business', function (array $body) {
            $body['d']['results'][0]['BusinessStatusText'] = 'Erledigt';

            return $body;
        });

        $this->get('/geschaeft/21.426')->assertOk();

        expect(OfficialChange::query()->where('kind', 'status')->exists())->toBeTrue()
            ->and($affair->refresh()->status)->toBe('Erledigt');
    });

    it('stops loading when too many visitors ask', function () {
        foreach (range(1, 20) as $ignored) {
            RateLimiter::hit('public-load:'.sha1('127.0.0.1'), 60);
        }

        $this->get('/geschaeft/21.426')->assertOk()
            ->assertInertia(fn ($page) => $page->where('state', 'throttled'));
        expect(OfficialAffair::query()->count())->toBe(0);
    });

    it('finds a Geschäft from the lookup field', function () {
        $this->get('/geschaeft?nummer=21.426')->assertRedirect('/geschaeft/21.426');
        $this->from('/')->get('/geschaeft?nummer=abc')->assertRedirect('/')->assertSessionHasErrors('nummer');
    });

    it('has a search page of its own', function () {
        $this->get('/geschaeft')->assertOk()
            ->assertInertia(fn ($page) => $page->component('public/Search'))
            ->assertSee('<meta name="description"', false);
        $this->from('/geschaeft')->get('/geschaeft?nummer=')->assertRedirect('/geschaeft')->assertSessionHasErrors('nummer');
    });
});

describe('result pages', function () {
    it('shows a result in all views, members linked to their pages', function () {
        pbProps('/geschaeft/21.426');
        $props = pbProps('/geschaeft/21.426/resultat/nr-33896');

        expect($props['state'])->toBe('ready')
            ->and($props['result']['yes'] + $props['result']['no'])->toBeGreaterThan(0)
            ->and($props['members'])->not->toBeEmpty()
            ->and($props['members'][0])->toHaveKeys(['personNumber', 'decision', 'parlGroup', 'canton'])
            ->and($props)->toHaveKeys(['committees', 'seatMap']);
    });

    it('answers 404 for a vote that is not part of the Geschäft', function () {
        pbProps('/geschaeft/21.426');

        $this->get('/geschaeft/21.426/resultat/nr-1')->assertNotFound();
    });

    it('finds the Geschäft of a result for both councils', function () {
        $this->get('/resultat/nr-33896')->assertRedirect('/geschaeft/21.426/resultat/nr-33896');
        $this->get('/resultat/sr-8755')->assertRedirect('/geschaeft/26.042/resultat/sr-8755');
    });
});

describe('member pages', function () {
    it('lists today\'s members', function () {
        $props = pbProps('/ratsmitglieder');

        expect(count($props['members']))->toBeGreaterThan(200)
            ->and($props['members'][0])->toHaveKeys(['personNumber', 'name', 'council', 'canton', 'parlGroup', 'party']);
    });

    it('shows how a National Council member voted, from the official source', function () {
        $props = pbProps('/ratsmitglied/3912');

        expect($props['person']['council'])->toBe('NR')
            ->and($props['votes']['state'])->toBe('ready')
            ->and($props['votes']['total'])->toBe(1)
            ->and($props['votes']['rows'][0])->toMatchArray(['key' => 'nr-33896', 'shortNumber' => '21.426'])
            ->and($props['votes']['rows'][0]['url'])->toEndWith('/geschaeft/21.426/resultat/nr-33896')
            ->and($props['interests'])->toHaveKeys(['register', 'lobbywatch']);
    });

    it('shows how a Council of States member voted, linking through the resolver', function () {
        $props = pbProps('/ratsmitglied/10805');

        expect($props['person']['council'])->toBe('SR')
            ->and(collect($props['votes']['rows'])->pluck('key')->sort()->values()->all())->toBe(['sr-8751', 'sr-8755'])
            ->and($props['votes']['rows'][0]['url'])->toContain('/resultat/sr-');
    });

    it('filters and pages the votes', function () {
        $props = pbProps('/ratsmitglied/10805?entscheid=no');

        expect($props['votes']['filter'])->toBe('no')
            ->and($props['votes']['rows'])->toBe([])
            ->and($props['votes']['counts'])->toBe(['yes' => 2]);
    });
});

describe('subscriptions', function () {
    beforeEach(function () {
        Notification::fake();
        pbProps('/geschaeft/21.426');
        $this->official = OfficialAffair::query()->where('short_number', '21.426')->sole();
    });

    it('asks for confirmation, then sends changes, until unsubscribed', function () {
        $this->post('/geschaeft/21.426/abonnieren', ['email' => 'Leserin@Example.ch'])->assertRedirect();

        $subscription = Subscription::query()->sole();
        expect($subscription)->email->toBe('leserin@example.ch')->confirmed_at->toBeNull();

        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, SubscriptionConfirmation::class, function ($n, $channels, $notifiable) use (&$token) {
            $token = $n->token;

            return $notifiable->routes['mail'] === 'leserin@example.ch';
        });

        // The link shows a button; the button confirms.
        $this->get("/abonnement/{$token}/bestaetigen")->assertOk()->assertInertia(fn ($page) => $page->where('done', false));
        $this->post("/abonnement/{$token}/bestaetigen")->assertRedirect();
        expect($subscription->fresh()->confirmed_at)->not->toBeNull();

        // Only changes after the confirmation.
        OfficialChange::query()->create(['official_affair_id' => $this->official->id, 'kind' => 'status', 'old' => ['status' => 'Alt'], 'new' => ['status' => 'Erledigt'], 'detected_at' => now()]);
        OfficialChange::query()->create(['official_affair_id' => $this->official->id, 'kind' => 'texts', 'new' => ['fields' => ['reason']], 'detected_at' => now()]);
        $this->artisan('votometer:notify-subscribers')->assertSuccessful();

        Notification::assertSentTo(new AnonymousNotifiable, AffairChanged::class, function (AffairChanged $n) {
            $html = (string) $n->toMail(new AnonymousNotifiable)->render();

            return count($n->changes) === 1 && str_contains($html, 'Erledigt') && str_contains($html, 'abmelden?') && str_contains($html, 'signature=');
        });

        // Nothing new: nothing sent.
        Notification::fake();
        $this->artisan('votometer:notify-subscribers')->assertSuccessful();
        Notification::assertNothingSent();

        $unsubscribe = URL::signedRoute('public.subscriptions.unsubscribe', ['subscription' => $subscription->id]);
        $this->get(route('public.subscriptions.unsubscribe', ['subscription' => $subscription->id]))->assertForbidden();
        $this->get($unsubscribe)->assertOk()->assertInertia(fn ($page) => $page->where('done', false));
        $this->post(URL::signedRoute('public.subscriptions.unsubscribe.store', ['subscription' => $subscription->id]))->assertRedirect();
        expect(Subscription::query()->count())->toBe(0);
    });

    it('answers the same to bots, repeated requests and existing subscribers', function () {
        $this->post('/geschaeft/21.426/abonnieren', ['email' => 'bot@example.ch', 'website' => 'https://spam.example'])->assertRedirect();
        expect(Subscription::query()->count())->toBe(0);

        $this->post('/geschaeft/21.426/abonnieren', ['email' => 'leserin@example.ch']);
        $this->post('/geschaeft/21.426/abonnieren', ['email' => 'leserin@example.ch']);
        Notification::assertSentTimes(SubscriptionConfirmation::class, 1);

        $this->post('/geschaeft/21.426/abonnieren', ['email' => 'kein-mail'])->assertSessionHasErrors('email');
    });

    it('forgets unconfirmed addresses after seven days', function () {
        $this->post('/geschaeft/21.426/abonnieren', ['email' => 'leserin@example.ch']);
        $this->travel(8)->days();

        $this->artisan('votometer:notify-subscribers')->assertSuccessful();

        expect(Subscription::query()->count())->toBe(0);
    });

    it('keeps subscribed Geschäfte up to date in the nightly sync', function () {
        $subscription = new Subscription(['email' => 'leserin@example.ch', 'official_affair_id' => $this->official->id]);
        $subscription->newToken();
        $subscription->confirmed_at = now();
        $subscription->save();
        $this->official->forceFill(['synced_at' => now()->subDays(3)])->save();

        SyncAffairsJob::dispatchSync();

        expect($this->official->fresh()->synced_at->isToday())->toBeTrue();
    });
});

it('serves portraits publicly, rate-limited', function () {
    $this->get('/portraets/999999')->assertNotFound();
});

it('doesn\'t let the portraits of the members list use up the limit for pages', function () {
    // As many portraits as the members list shows, and then some.
    foreach (range(1, 300) as $ignored) {
        $this->get('/portraets/999999')->assertNotFound();
    }

    $this->get('/ratsmitglieder')->assertOk();
    $this->get('/geschaeft/21.426')->assertOk();
});
