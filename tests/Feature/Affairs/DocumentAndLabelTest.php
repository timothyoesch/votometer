<?php

use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\Label;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
});

function pdf(string $name = 'fahne.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
}

describe('documents', function () {
    it('uploads a PDF to the private disk and serves it to members only', function () {
        $this->actingAs($this->editor)
            ->post(route('workspaces.affairs.documents.store', [$this->workspace, $this->affair]), [
                'kind' => 'fahne', 'title' => 'Fahne Wintersession', 'file' => pdf(),
            ])
            ->assertSessionHasNoErrors();

        $document = AffairDocument::query()->sole();
        $media = $document->file();
        expect($media)->not->toBeNull()->and($media->disk)->toBe('local');
        Storage::disk('local')->assertExists($media->getPathRelativeToRoot());

        $url = route('workspaces.affairs.documents.show', [$this->workspace, $this->affair, $document]);
        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $outsider = memberOf(Workspace::factory()->create(), WorkspaceRole::Owner);
        $this->actingAs($outsider)->get($url)->assertNotFound();
    });

    it('stores links and forwards to them', function () {
        $this->actingAs($this->editor)->post(route('workspaces.affairs.documents.store', [$this->workspace, $this->affair]), [
            'kind' => 'bericht', 'title' => 'Kommissionsbericht', 'url' => 'https://www.parlament.ch/bericht.pdf',
        ])->assertSessionHasNoErrors();

        $document = AffairDocument::query()->sole();
        $this->get(route('workspaces.affairs.documents.show', [$this->workspace, $this->affair, $document]))
            ->assertRedirect('https://www.parlament.ch/bericht.pdf');
    });

    it('needs either a link or a PDF, and only PDFs', function () {
        $this->actingAs($this->editor);
        $url = route('workspaces.affairs.documents.store', [$this->workspace, $this->affair]);

        $this->post($url, ['kind' => 'fahne', 'title' => 'Leer'])->assertSessionHasErrors(['url', 'file']);
        $this->post($url, ['kind' => 'fahne', 'title' => 'Bild', 'file' => UploadedFile::fake()->image('x.png')])->assertSessionHasErrors('file');
        $this->post($url, ['kind' => 'fahne', 'title' => 'Skript', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');

        expect(AffairDocument::query()->count())->toBe(0);
    });

    it('deletes the document with its file', function () {
        $this->actingAs($this->editor)->post(route('workspaces.affairs.documents.store', [$this->workspace, $this->affair]), [
            'kind' => 'fahne', 'title' => 'Fahne', 'file' => pdf(),
        ]);
        $document = AffairDocument::query()->sole();
        $path = $document->file()->getPathRelativeToRoot();

        $this->delete(route('workspaces.affairs.documents.destroy', [$this->workspace, $this->affair, $document]))->assertRedirect();

        expect(AffairDocument::query()->count())->toBe(0)
            ->and(Activity::query()->where('event', 'document.deleted')->exists())->toBeTrue();
        Storage::disk('local')->assertMissing($path);
    });

    it('does not let viewers add documents', function () {
        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))
            ->post(route('workspaces.affairs.documents.store', [$this->workspace, $this->affair]), [
                'kind' => 'fahne', 'title' => 'Fahne', 'url' => 'https://example.ch',
            ])
            ->assertForbidden();
    });
});

describe('labels', function () {
    it('creates, renames, recolours and deletes labels', function () {
        $this->actingAs($this->editor);

        $this->post(route('workspaces.labels.store', $this->workspace), ['name' => ' Tierschutz ', 'color' => '#16a34a'])->assertSessionHasNoErrors();
        $label = Label::query()->sole();
        expect($label->only('name', 'color'))->toBe(['name' => 'Tierschutz', 'color' => '#16A34A']);

        $this->affair->labels()->sync([$label->id]);
        $this->patch(route('workspaces.labels.update', [$this->workspace, $label]), ['name' => 'Tierwohl', 'color' => '#000000'])->assertSessionHasNoErrors();
        expect($label->refresh()->name)->toBe('Tierwohl');

        $this->delete(route('workspaces.labels.destroy', [$this->workspace, $label]))->assertRedirect();
        expect(Label::query()->count())->toBe(0)
            ->and($this->affair->labels()->count())->toBe(0);
    });

    it('keeps names unique per workspace, not globally', function () {
        Label::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Tierschutz']);
        Label::factory()->create(['workspace_id' => Workspace::factory()->create()->id, 'name' => 'Klima']);
        $this->actingAs($this->editor);

        $this->post(route('workspaces.labels.store', $this->workspace), ['name' => 'Tierschutz', 'color' => '#000000'])->assertSessionHasErrors('name');
        $this->post(route('workspaces.labels.store', $this->workspace), ['name' => 'Klima', 'color' => '#000000'])->assertSessionHasNoErrors();
    });

    it('shows labels to viewers but lets only editors change them', function () {
        $label = Label::factory()->create(['workspace_id' => $this->workspace->id]);
        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer));

        $this->get(route('workspaces.labels.index', $this->workspace))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('labels', 1)->where('palette', Label::PALETTE)->where('can.manage', false));
        $this->patch(route('workspaces.labels.update', [$this->workspace, $label]), ['name' => 'X', 'color' => '#000000'])->assertForbidden();
    });
});

describe('label picker', function () {
    it('assigns labels and creates a new one in the same request', function () {
        $existing = Label::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Kernanliegen']);
        $this->actingAs($this->editor);

        $this->put(route('workspaces.affairs.labels.update', [$this->workspace, $this->affair]), [
            'labels' => [$existing->id],
            'create' => ' Allianz Tierwohl ',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $created = Label::query()->where('name', 'Allianz Tierwohl')->sole();
        expect($this->affair->labels()->pluck('labels.id')->sort()->values()->all())->toBe(collect([$existing->id, $created->id])->sort()->values()->all())
            ->and($created->color)->toBeIn(Label::PALETTE)
            ->and(Activity::query()->where('event', 'affair.labels_changed')->exists())->toBeTrue();

        // Same name again (other case) reuses the label.
        $this->put(route('workspaces.affairs.labels.update', [$this->workspace, $this->affair]), [
            'labels' => [], 'create' => 'allianz tierwohl',
        ])->assertSessionHasNoErrors();
        expect(Label::query()->count())->toBe(2)
            ->and($this->affair->labels()->pluck('labels.id')->all())->toBe([$created->id]);
    });

    it('removes all labels with an empty list', function () {
        $label = Label::factory()->create(['workspace_id' => $this->workspace->id]);
        $this->affair->labels()->sync([$label->id]);

        $this->actingAs($this->editor)
            ->put(route('workspaces.affairs.labels.update', [$this->workspace, $this->affair]), ['labels' => []])
            ->assertSessionHasNoErrors();

        expect($this->affair->labels()->count())->toBe(0);
    });

    it('rejects labels of another workspace', function () {
        $foreign = Label::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);

        $this->actingAs($this->editor)
            ->put(route('workspaces.affairs.labels.update', [$this->workspace, $this->affair]), ['labels' => [$foreign->id]])
            ->assertSessionHasErrors('labels.0');
    });

    it('forbids viewers', function () {
        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))
            ->put(route('workspaces.affairs.labels.update', [$this->workspace, $this->affair]), ['labels' => []])
            ->assertForbidden();
    });
});
