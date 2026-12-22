<?php

use App\Agreements\Acceptances;
use App\Agreements\Agreement;
use App\Agreements\AgreementDocument;
use App\Models\AgreementAcceptance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Nutzungsbedingungen and Kommissions-Vereinbarung (D-102).
 */
beforeEach(fn () => AgreementDocument::forget());
afterEach(fn () => AgreementDocument::forget());

/** Copies the agreements with a higher version, as a new release would. */
function bumpAgreement(Agreement $agreement, int $version): void
{
    $dir = storage_path('framework/testing/agreements-'.getmypid());
    File::ensureDirectoryExists($dir);
    foreach (File::files(resource_path('agreements')) as $file) {
        File::copy($file->getPathname(), "{$dir}/{$file->getFilename()}");
    }
    $path = "{$dir}/{$agreement->value}.md";
    File::put($path, preg_replace('/^version: \d+$/m', "version: {$version}", File::get($path)));

    config(['votometer.agreements_path' => $dir]);
    AgreementDocument::forget();
}

/** Every answer right, every statement confirmed. */
function agreementPayload(array $overrides = []): array
{
    $document = Agreement::Committee->document();

    return [
        'version' => $document->version,
        'statements' => array_fill(0, count($document->statements), true),
        'answers' => array_column($document->cases, 'correct'),
        ...$overrides,
    ];
}

describe('the texts in the repository', function () {
    it('are drafts with a version', function (Agreement $agreement) {
        $document = $agreement->document();

        expect($document->version)->toBeGreaterThanOrEqual(1)
            ->and($document->draft)->toBe('Entwurf – rechtliche Prüfung ausstehend')
            ->and($document->html)->toContain('<p>');
    })->with(Agreement::cases());

    it('give the Kommissions-Vereinbarung five statements and three cases with one right answer', function () {
        $document = Agreement::Committee->document();

        expect($document->statements)->toHaveCount(5)
            ->and($document->cases)->toHaveCount(3)
            ->and($document->cases[0]['question'])->toContain('wie X in der Kommission gestimmt hat');
        foreach ($document->cases as $case) {
            expect($case['options'][$case['correct']] ?? null)->toBeString()->and($case['explanation'])->not->toBe('');
        }
        // «Nothing about X's vote» is right.
        expect($document->cases[0]['options'][$document->cases[0]['correct']])->toBe('Nichts über die Stimme von X.');
    });

    it('refuses a text without front matter', function () {
        $dir = storage_path('framework/testing/agreements-broken');
        File::ensureDirectoryExists($dir);
        File::put("{$dir}/nutzungsbedingungen.md", "# Ohne Kopf\n");
        config(['votometer.agreements_path' => $dir]);

        expect(fn () => Agreement::Terms->document())->toThrow(RuntimeException::class);
    });

    it('strips HTML from the Markdown', function () {
        bumpAgreement(Agreement::Terms, 2);
        $path = config('votometer.agreements_path').'/nutzungsbedingungen.md';
        File::append($path, "\n<script>alert(1)</script>\n\n[Link](javascript:alert(1))\n");
        AgreementDocument::forget();

        expect(Agreement::Terms->document()->html)->not->toContain('<script>')->not->toContain('javascript:');
    });
});

describe('Nutzungsbedingungen', function () {
    it('asks a new user before anything else, and returns them where they wanted to go', function () {
        $user = User::factory()->withoutTerms()->create();
        $this->actingAs($user);

        $this->get(route('workspaces.index'))->assertRedirect(route('terms.show'));
        $this->getJson(route('dashboard'))->assertForbidden();
        // The settings stay open, e.g. to delete the account.
        $this->get(route('profile.edit'))->assertOk();

        $this->get(route('terms.show'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('agreements/Terms')
            ->where('signedIn', true)
            ->where('acceptedAt', null)
            ->where('newVersion', false)
            ->where('agreement.version', Agreement::Terms->version()));

        $this->post(route('terms.accept'), ['version' => Agreement::Terms->version()])->assertRedirect(route('workspaces.index'));

        expect(Acceptances::hasAccepted($user, Agreement::Terms))->toBeTrue()
            ->and(Activity::query()->where('description', 'agreement.accepted')->sole()->properties->only(['agreement', 'version'])->all())
            ->toEqual(['agreement' => 'nutzungsbedingungen', 'version' => Agreement::Terms->version()]);
        $this->get(route('workspaces.index'))->assertOk();
    });

    it('asks again for a new version', function () {
        $user = User::factory()->create();
        bumpAgreement(Agreement::Terms, Agreement::Terms->version() + 1);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('terms.show'));
        $this->get(route('terms.show'))->assertInertia(fn (AssertableInertia $page) => $page->where('newVersion', true));

        // A page opened before the new version: no acceptance of a text not seen.
        $this->post(route('terms.accept'), ['version' => Agreement::Terms->version() - 1])->assertSessionHasErrors('version');
        $this->post(route('terms.accept'), ['version' => Agreement::Terms->version()])->assertRedirect(route('dashboard'));

        expect(AgreementAcceptance::query()->where('user_id', $user->id)->pluck('version')->sort()->values()->all())->toBe([1, 2]);
    });

    it('can be read without an account', function () {
        $this->get(route('terms.show'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signedIn', false)
            ->where('agreement.title', 'Nutzungsbedingungen'));
        $this->post(route('terms.accept'), ['version' => 1])->assertRedirect(route('login'));
    });
});

describe('Kommissions-Vereinbarung', function () {
    beforeEach(function () {
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    });

    it('shows statements and questions, but not the answers', function () {
        $this->get(route('committee-agreement.show'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('agreements/Committee')
            ->has('agreement.statements', 5)
            ->has('agreement.questions', 3)
            ->missing('agreement.questions.0.correct')
            ->missing('agreement.questions.0.explanation')
            ->where('acceptedAt', null)
            ->where('twoFactor', false));
    });

    it('checks one answer and explains it either way', function () {
        $case = Agreement::Committee->document()->cases[0];
        $wrong = $case['correct'] === 0 ? 1 : 0;

        $this->postJson(route('committee-agreement.check'), ['case' => 0, 'answer' => $wrong])
            ->assertOk()->assertExactJson(['correct' => false, 'explanation' => $case['explanation']]);
        $this->postJson(route('committee-agreement.check'), ['case' => 0, 'answer' => $case['correct']])
            ->assertJsonPath('correct', true);
        $this->postJson(route('committee-agreement.check'), ['case' => 3, 'answer' => 0])->assertUnprocessable();
    });

    it('wants every statement and every right answer', function () {
        $payload = agreementPayload();
        $statements = $payload['statements'];
        $statements[4] = false;
        $answers = $payload['answers'];
        $answers[1] = ($answers[1] + 1) % 3;

        $this->post(route('committee-agreement.store'), agreementPayload(['statements' => $statements]))->assertSessionHasErrors('statements.4');
        $this->post(route('committee-agreement.store'), agreementPayload(['statements' => array_slice($statements, 0, 4)]))->assertSessionHasErrors('statements');
        $this->post(route('committee-agreement.store'), agreementPayload(['answers' => $answers]))
            ->assertSessionHasErrors(['answers' => __('agreements.committee.answers_wrong')]);

        expect(Acceptances::hasAccepted($this->user, Agreement::Committee))->toBeFalse();
    });

    it('is accepted per version and asked again after a new one', function () {
        $this->post(route('committee-agreement.store'), agreementPayload())->assertSessionHasNoErrors()->assertRedirect(route('committee-agreement.show'));
        expect(Acceptances::hasAccepted($this->user, Agreement::Committee))->toBeTrue();
        $this->get(route('committee-agreement.show'))->assertInertia(fn (AssertableInertia $page) => $page->whereNot('acceptedAt', null));

        bumpAgreement(Agreement::Committee, 2);
        expect(Acceptances::hasAccepted($this->user, Agreement::Committee))->toBeFalse();
        $this->get(route('committee-agreement.show'))->assertInertia(fn (AssertableInertia $page) => $page->where('acceptedAt', null)->where('newVersion', true));

        $this->post(route('committee-agreement.store'), agreementPayload(['version' => 1]))->assertSessionHasErrors('version');
        $this->post(route('committee-agreement.store'), agreementPayload())->assertSessionHasNoErrors();
        expect(Activity::query()->where('description', 'agreement.accepted')->count())->toBe(2);
    });

    it('needs the Nutzungsbedingungen first', function () {
        $this->actingAs(User::factory()->withoutTerms()->create())
            ->get(route('committee-agreement.show'))->assertRedirect(route('terms.show'));
    });
});
