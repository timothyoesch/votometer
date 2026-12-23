<?php

namespace App\Providers;

use App\Actions\Affairs\RefreshOfficialAffair;
use App\Committees\CommitteeVisibility;
use App\Events\OfficialAffairImported;
use App\Guests\GuestService;
use App\Guests\GuestSession;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\Assessment;
use App\Models\Circle;
use App\Models\Comment;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Label;
use App\Models\Organisation;
use App\Models\Parliament\OfficialResolution;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\ParlGroup;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\ScenarioVerification;
use App\Models\SyncRun;
use App\Models\Task;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoteSubstitution;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\CurrentActor;
use App\Support\CurrentWorkspace;
use App\Support\Translation\SwissOrthographyLoader;
use App\Support\UserSessionHandler;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
        $this->app->scoped(CommitteeVisibility::class);
        $this->app->scoped(CurrentActor::class);

        // «ss» instead of «ß» in all German translations, including vendor packages.
        $this->app->extend('translation.loader', fn (Loader $loader) => new SwissOrthographyLoader($loader));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureMorphMap();
        $this->configureBlueprintMacros();
        $this->configureRateLimiting();
        $this->configureGuests();
    }

    /**
     * Invite-link guests (PLAN.md §7.4): the «guest» guard, and claiming what
     * someone did as a guest when they sign in in the same browser.
     */
    protected function configureGuests(): void
    {
        Auth::viaRequest('guest-cookie', function (Request $request): ?Guest {
            $guest = GuestSession::find($request, GuestSession::affairIdOf($request));

            return $guest?->isActive() ? $guest : null;
        });

        // Same as Laravel's own «database» driver, except for `user_id`.
        Session::extend('database', fn (Application $app) => new UserSessionHandler(
            DB::connection(config('session.connection')), config('session.table'), config('session.lifetime'), $app,
        ));

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->markActivated();
            }

            $token = GuestSession::token(request());

            if ($token !== null && $event->user instanceof User) {
                app(GuestService::class)->claim($event->user, $token);
            }
        });

        // Workspace copies follow every import of an official affair (D-113).
        Event::listen(OfficialAffairImported::class, [RefreshOfficialAffair::class, 'applyEverywhere']);

        // A password of one's own is the other first use (D-093).
        Event::listen(function (PasswordReset $event): void {
            if ($event->user instanceof User) {
                $event->user->markActivated();
            }
        });
    }

    /**
     * Assessment clicks: fast keyboard work is fine, scripts are not.
     */
    protected function configureRateLimiting(): void
    {
        // Public pages (D-109): per address; loading from the sources has its own limits.
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(120)->by('public:'.sha1((string) $request->ip())));
        // Portraits: a members list loads them all; browsers cache them for a week.
        RateLimiter::for('public-portraits', fn (Request $request) => Limit::perMinute(1000)->by('public-portraits:'.sha1((string) $request->ip())));
        RateLimiter::for('assessments', fn (Request $request) => Limit::perMinute(180)->by(match (true) {
            $request->user() !== null => 'user:'.$request->user()->getAuthIdentifier(),
            // Runs before ResolveGuest; several guests may share one address.
            GuestSession::token($request) !== null => 'guest:'.hash('sha256', (string) GuestSession::token($request)),
            default => 'ip:'.$request->ip(),
        }));
    }

    /**
     * Short, stable type names in polymorphic columns (audit log, actor columns).
     */
    protected function configureMorphMap(): void
    {
        Relation::enforceMorphMap([
            'user' => User::class,
            'organisation' => Organisation::class,
            'workspace' => Workspace::class,
            'workspace_invitation' => WorkspaceInvitation::class,
            'person' => Person::class,
            'parl_group' => ParlGroup::class,
            'sync_run' => SyncRun::class,
            'affair' => Affair::class,
            'affair_document' => AffairDocument::class,
            'label' => Label::class,
            'vote' => Vote::class,
            'vote_substitution' => VoteSubstitution::class,
            'result' => Result::class,
            'scenario' => Scenario::class,
            'assessment' => Assessment::class,
            'scenario_verification' => ScenarioVerification::class,
            'comment' => Comment::class,
            'task' => Task::class,
            'invite_link' => InviteLink::class,
            'guest' => Guest::class,
            'circle' => Circle::class,
            // Subjects of the official change log (D-094).
            'official_vote' => OfficialVote::class,
            'official_resolution' => OfficialResolution::class,
        ]);
    }

    protected function configureBlueprintMacros(): void
    {
        /*
         * Actor columns `{name}_type` / `{name}_id`. String IDs, because users
         * have integer keys and guests have UUIDs.
         */
        Blueprint::macro('actor', function (string $name, bool $nullable = true) {
            /** @var Blueprint $this */
            $type = $this->string("{$name}_type");
            $id = $this->string("{$name}_id");

            if ($nullable) {
                $type->nullable();
                $id->nullable();
            }

            $this->index(["{$name}_type", "{$name}_id"]);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Swiss formats and wording for diffForHumans(), isoFormat() etc.
        CarbonImmutable::setLocale('de_CH');

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
