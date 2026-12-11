<?php

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasActors;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentActor;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/**
 * Stand-in for the workspace models of later phases (affairs, votes, …).
 */
class WorkspaceNote extends Model
{
    use BelongsToWorkspace, HasActors;

    protected $table = 'test_workspace_notes';

    protected $guarded = [];

    public function updatedBy(): MorphTo
    {
        return $this->actorRelation('updated_by');
    }
}

beforeEach(function () {
    Schema::create('test_workspace_notes', function (Blueprint $table) {
        $table->id();
        $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
        $table->string('body');
        $table->actor('updated_by');
        $table->timestamps();
    });
});

it('only sees rows of the current workspace', function () {
    $a = Workspace::factory()->create();
    $b = Workspace::factory()->create();
    WorkspaceNote::query()->create(['workspace_id' => $a->id, 'body' => 'A']);
    WorkspaceNote::query()->create(['workspace_id' => $b->id, 'body' => 'B']);

    app(CurrentWorkspace::class)->set($a);

    expect(WorkspaceNote::query()->pluck('body')->all())->toBe(['A'])
        ->and(WorkspaceNote::query()->where('body', 'B')->first())->toBeNull();
});

it('sees everything outside a workspace request (console, admin)', function () {
    WorkspaceNote::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'body' => 'A']);
    WorkspaceNote::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'body' => 'B']);

    expect(WorkspaceNote::query()->count())->toBe(2);
});

it('fills the workspace from the current request', function () {
    $workspace = Workspace::factory()->create();
    app(CurrentWorkspace::class)->set($workspace);

    $note = WorkspaceNote::query()->create(['body' => 'A']);

    expect($note->workspace_id)->toBe($workspace->id)
        ->and($note->belongsToWorkspace($workspace))->toBeTrue();
});

it('refuses rows without a workspace', function () {
    WorkspaceNote::query()->create(['body' => 'A']);
})->throws(LogicException::class);

it('stores and resolves actors', function () {
    $user = User::factory()->create();
    $note = WorkspaceNote::query()->make(['workspace_id' => Workspace::factory()->create()->id, 'body' => 'A']);
    $note->setActor('updated_by', $user)->save();

    $fresh = WorkspaceNote::query()->with('updatedBy')->findOrFail($note->id);

    expect($fresh->updated_by_type)->toBe('user')
        ->and($fresh->updated_by_id)->toBe((string) $user->id)
        ->and($fresh->updatedBy?->is($user))->toBeTrue()
        ->and($fresh->actorIs('updated_by', $user))->toBeTrue()
        ->and($fresh->actorIs('updated_by', User::factory()->create()))->toBeFalse();
});

it('finds the current actor', function () {
    expect(app(CurrentActor::class)->get())->toBeNull();

    $user = User::factory()->create();
    $this->actingAs($user);

    expect(app(CurrentActor::class)->get()?->actorKey())->toBe((string) $user->id);
});
