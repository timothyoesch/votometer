<?php

namespace App\Providers;

use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\Assessment;
use App\Models\Comment;
use App\Models\Label;
use App\Models\Organisation;
use App\Models\Parliament\ParlGroup;
use App\Models\Parliament\Person;
use App\Models\Scenario;
use App\Models\ScenarioVerification;
use App\Models\SyncRun;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\CurrentActor;
use App\Support\CurrentWorkspace;
use App\Support\Translation\SwissOrthographyLoader;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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
    }

    /**
     * Assessment clicks: fast keyboard work is fine, scripts are not.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('assessments', fn (Request $request) => Limit::perMinute(180)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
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
            'scenario' => Scenario::class,
            'assessment' => Assessment::class,
            'scenario_verification' => ScenarioVerification::class,
            'comment' => Comment::class,
        ]);
    }

    protected function configureBlueprintMacros(): void
    {
        /*
         * Actor columns `{name}_type` / `{name}_id`. String IDs, because users
         * have integer keys and guests (Phase 5) have UUIDs.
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
