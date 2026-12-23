<?php

/*
 * The public pages read only official tables (D-109): no workspace model,
 * nothing that knows workspaces. Every model directly in App\Models is
 * workspace data; official data lives in App\Models\Parliament, public
 * subscriptions in App\Models\Public.
 */

$workspaceModels = array_map(
    fn (string $file) => 'App\\Models\\'.basename($file, '.php'),
    glob(dirname(__DIR__, 2).'/app/Models/*.php') ?: [],
);

$public = ['App\Http\Controllers\Public', 'App\Http\Presenters\Public', 'App\Parliament\Public', 'App\Jobs\Public'];

arch('public code uses no workspace model')
    ->expect($public)
    ->not->toUse([
        ...$workspaceModels,
        'App\Models\Concerns\BelongsToWorkspace',
        'App\Models\Scopes\WorkspaceScope',
        'App\Committees',
        'App\Tally',
        'App\Comments',
        'App\Http\Presenters\AffairPresenter',
        'App\Http\Presenters\AffairPage',
        'App\Http\Presenters\VotePage',
        'App\Http\Presenters\ResultPresenter',
    ]);

it('knows the workspace models', function () use ($workspaceModels) {
    expect($workspaceModels)->toContain('App\Models\Affair', 'App\Models\Workspace', 'App\Models\Comment', 'App\Models\Vote', 'App\Models\Task')
        ->not->toContain('App\Models\Parliament\Person');
});
