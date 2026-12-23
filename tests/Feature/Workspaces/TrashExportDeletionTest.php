<?php

use App\Documents\TextDocuments;
use App\Enums\Council;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\Workspaces\Pages\EditWorkspace;
use App\Filament\Resources\Workspaces\WorkspaceResource;
use App\Jobs\Workspaces\ExportWorkspaceJob;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\Comment;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\Task;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Models\WorkspaceExport;
use App\Notifications\ExportReady;
use App\Notifications\WorkspaceDeletionRequested;
use App\Support\Audit;
use App\Workspaces\Trash;
use App\Workspaces\WorkspaceDeletion;
use App\Workspaces\WorkspaceExporter;
use Filament\Actions\DeleteAction;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Trash, export and deletion of a workspace (D-111).
 */

beforeEach(function () {
    $this->workspace = Workspace::factory()->create(['name' => 'Team Anna', 'committee_work' => true]);
    $this->owner = memberOf($this->workspace, WorkspaceRole::Owner);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->viewer = memberOf($this->workspace, WorkspaceRole::Viewer);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id, 'title' => 'Pelzimport']);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt', 'title' => 'Gesamtabstimmung']);
});

function teUrl(string $name, array $params = []): string
{
    return route("workspaces.{$name}", [test()->workspace, ...$params]);
}

function teItems(?User $as = null): array
{
    return test()->actingAs($as ?? test()->editor)->get(teUrl('trash.index'))->assertOk()->viewData('page')['props']['items'];
}

describe('the trash', function () {
    it('holds what was deleted, by whom, and restores a Geschäft with what went with it', function () {
        $scenario = new Scenario(['name' => 'Pessimistisch', 'is_main' => false]);
        $scenario->forceFill(['workspace_id' => $this->workspace->id, 'vote_id' => $this->vote->id])->save();
        // Deleted earlier, on its own.
        $this->actingAs($this->editor)->delete(route('workspaces.affairs.votes.scenarios.destroy', [$this->workspace, $this->affair, $this->vote, $scenario]))->assertRedirect();

        $this->delete(route('workspaces.affairs.destroy', [$this->workspace, $this->affair]))->assertRedirect();

        // The Geschäft is listed; the scenario only once its Geschäft is back.
        $items = teItems();
        expect(collect($items)->pluck('key')->all())->toBe(["affair:{$this->affair->id}"])
            ->and($items[0]['deletedBy'])->toBe($this->editor->name);

        $this->post(teUrl('trash.restore', ['item' => "affair:{$this->affair->id}"]))->assertRedirect();

        expect(Affair::query()->whereKey($this->affair->id)->exists())->toBeTrue()
            // What was deleted with it is back: the Entscheid was never deleted on its own.
            ->and(Vote::query()->whereKey($this->vote->id)->exists())->toBeTrue()
            // What was deleted before stays in the trash.
            ->and(Scenario::query()->whereKey($scenario->id)->exists())->toBeFalse()
            ->and(collect(teItems())->pluck('key')->all())->toBe(["scenario:{$scenario->id}"]);
    });

    it('lets editors restore, owners delete for good, and readers nothing', function () {
        $this->actingAs($this->editor)->delete(route('workspaces.affairs.votes.destroy', [$this->workspace, $this->affair, $this->vote]));
        $key = "vote:{$this->vote->id}";

        $this->actingAs($this->viewer)->get(teUrl('trash.index'))->assertForbidden();
        $this->actingAs($this->viewer)->post(teUrl('trash.restore', ['item' => $key]))->assertForbidden();
        $this->actingAs($this->editor)->delete(teUrl('trash.destroy', ['item' => $key]))->assertForbidden();

        $this->actingAs($this->owner)->delete(teUrl('trash.destroy', ['item' => $key]))->assertRedirect();
        expect(Vote::withTrashed()->whereKey($this->vote->id)->exists())->toBeFalse();
    });

    it('hides tasks of a trashed Geschäft from the task list until it is back', function () {
        $task = new Task(['title' => 'Nachfragen', 'affair_id' => $this->affair->id]);
        $task->forceFill(['workspace_id' => $this->workspace->id])->save();
        $loose = new Task(['title' => 'Ohne Geschäft']);
        $loose->forceFill(['workspace_id' => $this->workspace->id])->save();
        $ids = fn () => collect($this->actingAs($this->editor)->get(route('workspaces.tasks.index', [$this->workspace, 'scope' => 'all']))
            ->viewData('page')['props']['tasks'])->pluck('id')->all();

        $this->affair->moveToTrash($this->editor);
        expect($ids())->toBe([$loose->id]);

        app(Trash::class)->restore(Affair::withTrashed()->findOrFail($this->affair->id), $this->editor);
        expect($ids())->toContain($task->id);
    });

    it('refuses to restore something whose place was taken', function () {
        $official = DB::table('official_affairs')->insertGetId(['parl_business_id' => 20210426, 'short_number' => '21.426', 'title_de' => 'X', 'created_at' => now(), 'updated_at' => now()]);
        $this->affair->forceFill(['official_affair_id' => $official])->save();
        $this->actingAs($this->editor)->delete(route('workspaces.affairs.destroy', [$this->workspace, $this->affair]));
        Affair::factory()->create(['workspace_id' => $this->workspace->id, 'official_affair_id' => $official]);

        $this->post(teUrl('trash.restore', ['item' => "affair:{$this->affair->id}"]))->assertSessionHasErrors('item');
    });

    it('deletes for good after 30 days, with the files of its documents', function () {
        Storage::fake('local');
        Storage::fake('public');
        $document = new AffairDocument(['kind' => 'other', 'title' => 'Unterlage']);
        $document->forceFill(['workspace_id' => $this->workspace->id, 'affair_id' => $this->affair->id])->save();
        $this->affair->moveToTrash($this->editor);

        $this->travel(29)->days();
        $this->artisan('votometer:purge')->assertSuccessful();
        expect(Affair::withTrashed()->whereKey($this->affair->id)->exists())->toBeTrue();

        $this->travel(2)->days();
        $this->artisan('votometer:purge')->assertSuccessful();
        expect(Affair::withTrashed()->whereKey($this->affair->id)->exists())->toBeFalse()
            ->and(Vote::withTrashed()->whereKey($this->vote->id)->exists())->toBeFalse()
            ->and(AffairDocument::query()->withoutGlobalScopes()->whereKey($document->id)->exists())->toBeFalse();
    });

    it('shows Kommission content only to those who may see it', function () {
        $spk = kommission('SPK-N', Council::NR);
        $secret = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt', 'title' => 'GEHEIM']);
        $secret->forceFill(['committee_id' => $spk->id])->save();
        $secret->moveToTrash($this->owner);

        expect(json_encode(teItems($this->editor)))->not->toContain('GEHEIM');

        $insider = User::factory()->withTwoFactor()->withCommitteeAgreement()->create();
        $this->workspace->addMember($insider, WorkspaceRole::Editor);
        circleIn($this->workspace, 'Staatspolitik', [$spk], [$insider]);
        expect(json_encode(teItems($insider)))->toContain('GEHEIM');
    });
});

describe('the export', function () {
    it('builds a ZIP without Kommission content and mails a link', function () {
        Notification::fake();
        $spk = kommission('SPK-N', Council::NR);
        $secret = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'kind' => 'gesamt', 'title' => 'GEHEIM-ENTSCHEID']);
        $secret->forceFill(['committee_id' => $spk->id])->save();
        $comment = new Comment(['affair_id' => $this->affair->id, 'commentable_type' => 'vote', 'commentable_id' => $secret->id, 'context_vote_id' => $secret->id, 'kind' => 'note', 'body_json' => ['type' => 'doc'], 'body_html' => '<p>GEHEIM</p>', 'body_text' => 'GEHEIM-KOMMENTAR']);
        $comment->workspace_id = $this->workspace->id;
        $comment->setActor('author', $this->owner);
        $comment->save();
        $task = new Task(['title' => 'Nachfragen', 'affair_id' => $this->affair->id]);
        $task->forceFill(['workspace_id' => $this->workspace->id])->save();
        $text = new AffairDocument(['kind' => 'text', 'title' => 'Argumentarium']);
        $text->forceFill(['workspace_id' => $this->workspace->id, 'affair_id' => $this->affair->id, 'body_json' => TextDocuments::EMPTY, 'body_html' => '<p></p>', 'version' => 1])->save();

        $this->actingAs($this->owner)->post(teUrl('exports.store'))->assertRedirect();

        $export = WorkspaceExport::query()->sole();
        expect($export->status)->toBe('ready')->and($export->expires_at->isFuture())->toBeTrue();

        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path($export->path));
        $names = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $all = implode("\n", array_map(fn ($name) => $zip->getFromName($name), $names));

        expect($names)->toContain('geschaefte.json', 'geschaefte.csv', 'entscheide.json', 'mitglieder.csv', 'aufgaben.json', 'LIESMICH.txt')
            ->and(collect($names)->first(fn ($n) => str_ends_with($n, '-argumentarium.md')))->not->toBeNull()
            ->and($all)->toContain('Pelzimport')->toContain('Gesamtabstimmung')->toContain('Nachfragen')
            ->not->toContain('GEHEIM');
        $zip->close();

        Notification::assertSentTo($this->owner, ExportReady::class, function (ExportReady $n) {
            $html = (string) $n->toMail($this->owner)->render();

            return str_contains($html, 'signature=') && ! str_contains($html, 'Pelzimport');
        });
        expect(Activity::query()->where('description', 'workspace.export_requested')->exists())->toBeTrue();

        Storage::disk('local')->deleteDirectory("exports/{$this->workspace->id}");
    });

    it('downloads only through the signed link, for owners, within 24 hours', function () {
        Notification::fake();
        $this->actingAs($this->owner)->post(teUrl('exports.store'));
        $export = WorkspaceExport::query()->sole();
        $signed = ExportReady::downloadUrl($export);

        $this->get(teUrl('exports.download', ['export' => $export->id]))->assertForbidden();
        $this->get($signed)->assertOk()->assertHeader('content-type', 'application/zip');
        $this->actingAs($this->editor)->get($signed)->assertForbidden();
        $this->actingAs($this->editor)->post(teUrl('exports.store'))->assertForbidden();

        $this->travel(25)->hours();
        $this->artisan('votometer:purge')->assertSuccessful();
        expect(WorkspaceExport::query()->count())->toBe(0)
            ->and(Storage::disk('local')->exists((string) $export->path))->toBeFalse();
    });

    it('fails gracefully', function () {
        $export = new WorkspaceExport;
        $export->workspace_id = $this->workspace->id;
        $export->save();
        $this->workspace->delete();

        expect(fn () => (new ExportWorkspaceJob($export->id))->handle(app(WorkspaceExporter::class)))
            ->toThrow(ModelNotFoundException::class);
    });
});

describe('deleting a workspace', function () {
    beforeEach(function () {
        // A valid code for the owner's second factor.
        app()->instance(TwoFactorAuthenticationProvider::class, new class implements TwoFactorAuthenticationProvider
        {
            public function generateSecretKey()
            {
                return 'secret';
            }

            public function qrCodeUrl($companyName, $companyEmail, $secret)
            {
                return '';
            }

            public function verify($secret, $code)
            {
                return $code === '123456';
            }
        });
    });

    it('asks for the name and a second factor, then locks the workspace', function () {
        Notification::fake();
        $other = memberOf($this->workspace, WorkspaceRole::Owner);
        $this->actingAs($this->owner);

        $this->delete(teUrl('data.destroy'), ['name' => 'Falscher Name', 'code' => '123456'])->assertSessionHasErrors('name');
        $this->delete(teUrl('data.destroy'), ['name' => 'Team Anna', 'code' => '000000'])->assertSessionHasErrors('code');
        $this->actingAs($this->editor)->delete(teUrl('data.destroy'), ['name' => 'Team Anna', 'code' => '123456'])->assertForbidden();

        $this->actingAs($this->owner)->delete(teUrl('data.destroy'), ['name' => 'Team Anna', 'code' => '123456'])
            ->assertRedirect(route('workspaces.index'));

        expect($this->workspace->fresh()->isLocked())->toBeTrue();
        Notification::assertSentTo($other, WorkspaceDeletionRequested::class);
        Notification::assertNotSentTo($this->owner, WorkspaceDeletionRequested::class);

        // Locked: gone for everyone, also for guests and in the lists.
        $this->get(route('workspaces.show', $this->workspace))->assertNotFound();
        $this->actingAs($this->editor)->get(route('workspaces.show', $this->workspace))->assertNotFound();
        $this->get(route('workspaces.index'))->assertInertia(fn ($page) => $page->where('workspaces', []));
    });

    it('can be cancelled within seven days, and is gone for good after them', function () {
        Storage::fake('local');
        $deletion = app(WorkspaceDeletion::class);
        $document = new AffairDocument(['kind' => 'other', 'title' => 'Unterlage']);
        $document->forceFill(['workspace_id' => $this->workspace->id, 'affair_id' => $this->affair->id])->save();
        Audit::log('affair.created', $this->affair, ['title' => 'Pelzimport'], $this->owner);

        $deletion->request($this->workspace, $this->owner);
        $deletion->cancel($this->workspace->fresh(), null);
        $this->actingAs($this->owner)->get(route('workspaces.show', $this->workspace))->assertOk();

        $deletion->request($this->workspace->fresh(), $this->owner);
        $this->travel(6)->days();
        $this->artisan('votometer:purge')->assertSuccessful();
        expect(Workspace::query()->whereKey($this->workspace->id)->exists())->toBeTrue();

        $this->travel(2)->days();
        $this->artisan('votometer:purge')->assertSuccessful();

        expect(Workspace::query()->whereKey($this->workspace->id)->exists())->toBeFalse()
            ->and(Affair::withTrashed()->withoutGlobalScopes()->count())->toBe(0)
            ->and(AffairDocument::query()->withoutGlobalScopes()->count())->toBe(0)
            ->and(Result::withTrashed()->withoutGlobalScopes()->count())->toBe(0)
            ->and(DB::table('workspace_user')->count())->toBe(0)
            // Only a minimal entry is left of its audit log.
            ->and(Activity::query()->where('subject_type', 'affair')->exists())->toBeFalse()
            ->and(Activity::query()->where('description', 'workspace.purged')->sole()->properties->all())
            ->toBe(['via' => 'web', 'workspace_id' => $this->workspace->id, 'requested_by_id' => $this->owner->id]);
    });

    it('lets super admins cancel or purge in Filament', function () {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        app(WorkspaceDeletion::class)->request($this->workspace, $this->owner);

        $this->actingAs($admin);
        $this->get(WorkspaceResource::getUrl('edit', ['record' => $this->workspace]))->assertOk();

        Livewire\Livewire::test(EditWorkspace::class, ['record' => $this->workspace->getRouteKey()])
            ->callAction('cancelDeletion');
        expect($this->workspace->fresh()->isLocked())->toBeFalse();

        Livewire\Livewire::test(EditWorkspace::class, ['record' => $this->workspace->getRouteKey()])
            ->callAction(DeleteAction::class);
        expect(Workspace::query()->whereKey($this->workspace->id)->exists())->toBeFalse()
            ->and(Activity::query()->where('description', 'workspace.purged')->exists())->toBeTrue();
    });
});

it('says on the export page that Kommission content stays out', function () {
    $this->actingAs($this->owner)->get(teUrl('data.show'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('workspaces/Data')->where('deletionDays', 7));
    $this->actingAs($this->editor)->get(teUrl('data.show'))->assertForbidden();
});

it('signs download links that a link from another workspace can\'t reuse', function () {
    $export = new WorkspaceExport;
    $export->workspace_id = Workspace::factory()->create()->id;
    $export->status = 'ready';
    $export->path = 'x.zip';
    $export->expires_at = now()->addDay();
    $export->save();

    $url = URL::temporarySignedRoute('workspaces.exports.download', now()->addDay(), ['workspace' => $this->workspace->slug, 'export' => $export->id]);
    $this->actingAs($this->owner)->get($url)->assertNotFound();
});
