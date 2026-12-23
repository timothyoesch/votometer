<?php

namespace App\Http\Controllers\Affairs;

use App\Contracts\Actor;
use App\Documents\TextDocuments;
use App\Enums\DocumentKind;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tally\PrintController;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\AffairDocumentVersion;
use App\Models\Guest;
use App\Models\User;
use App\Models\Workspace;
use App\Pdf\Gotenberg;
use App\Pdf\PdfUnavailable;
use App\Support\Audit;
use App\Support\RichText\TiptapMarkdown;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documents of an affair: PDF uploads on the private disk, served only
 * through this controller (PLAN.md §8), links, and text documents written
 * in Votometer (D-098).
 */
class AffairDocumentController extends Controller
{
    public function __construct(private readonly TextDocuments $texts) {}

    public function store(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('create', AffairDocument::class);

        if ($request->input('kind') === DocumentKind::Text->value) {
            return $this->storeText($request, $workspace, $affair);
        }

        $validated = $request->validate([
            'kind' => ['required', Rule::enum(DocumentKind::class)->except([DocumentKind::Text])],
            'title' => ['required', 'string', 'max:255'],
            'url' => ['nullable', 'required_without:file', 'prohibits:file', 'url:https,http', 'max:2000'],
            'file' => ['nullable', 'required_without:url', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $document = DB::transaction(function () use ($validated, $workspace, $affair, $user, $request) {
            $document = new AffairDocument([
                'kind' => $validated['kind'],
                'title' => $validated['title'],
                'url' => $validated['url'] ?? null,
            ]);
            $document->workspace_id = $workspace->id;
            $document->affair_id = $affair->id;
            $document->created_by = $user->id;
            $document->save();

            if ($request->hasFile('file')) {
                $document->addMediaFromRequest('file')->toMediaCollection(AffairDocument::COLLECTION);
            }

            return $document;
        });

        $affair->touch();
        Audit::log('document.added', $document, ['affair_id' => $affair->id, 'title' => $document->title], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.documents.added')]);

        return back();
    }

    /**
     * Opens an uploaded PDF in the browser, forwards to a linked document, or
     * shows a text document.
     */
    public function show(Workspace $workspace, Affair $affair, AffairDocument $document): Response
    {
        Gate::authorize('view', $document);

        if ($document->isText()) {
            /** @var Actor $actor */
            $actor = request()->user();

            return Inertia::render('documents/Show', $this->textProps($affair, $document, $actor, request()->integer('version') ?: null))
                ->toResponse(request());
        }

        $file = $document->file();

        if ($file === null) {
            abort_if($document->url === null, 404);

            return redirect()->away($document->url);
        }

        $response = $file->toInlineResponse(request());
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /**
     * A new version of a text document (D-098).
     */
    public function update(Request $request, Workspace $workspace, Affair $affair, AffairDocument $document): RedirectResponse
    {
        Gate::authorize('update', $document);
        abort_unless($document->isText(), 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'array'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $saved = $this->texts->save($document, $validated['title'], $validated['body'], (int) $validated['version'], $user);
        $affair->touch();
        Inertia::flash('toast', ['type' => 'success', 'message' => __($saved ? 'affairs.documents.text.saved' : 'affairs.documents.text.unchanged')]);

        return back();
    }

    public function restore(Request $request, Workspace $workspace, Affair $affair, AffairDocument $document, int $version): RedirectResponse
    {
        Gate::authorize('update', $document);
        abort_unless($document->isText(), 404);

        /** @var User $user */
        $user = $request->user();
        $this->texts->restore($document, $document->versions()->where('version', $version)->firstOrFail(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.documents.text.restored', ['version' => $version])]);

        return redirect()->route('workspaces.affairs.documents.show', [$workspace, $affair, $document]);
    }

    /**
     * Pins the text as the affair's Briefing, or takes it off again.
     */
    public function briefing(Request $request, Workspace $workspace, Affair $affair, AffairDocument $document): RedirectResponse
    {
        Gate::authorize('update', $document);
        abort_unless($document->isText(), 404);

        /** @var User $user */
        $user = $request->user();
        $pin = $request->boolean('pinned');
        $pin ? $this->texts->pin($document, $user) : $this->texts->unpin($document, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($pin ? 'affairs.documents.text.pinned' : 'affairs.documents.text.unpinned')]);

        return back();
    }

    /**
     * The text as Markdown, to download.
     */
    public function markdown(Workspace $workspace, Affair $affair, AffairDocument $document): Response
    {
        Gate::authorize('view', $document);
        abort_unless($document->isText(), 404);

        $name = Str::slug($document->title) ?: 'dokument';

        return response(TiptapMarkdown::convert($document->body_json ?? []), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'.md"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * A text document as PDF (D-099, D-108); members and guests alike.
     */
    public function pdf(Workspace $workspace, Affair $affair, AffairDocument $document, Gotenberg $gotenberg): HttpResponse|RedirectResponse
    {
        Gate::authorize('view', $document);
        abort_unless($document->isText(), 404);

        try {
            $pdf = $gotenberg->render(view('print.document', ['affair' => $affair, 'document' => $document])->render());
        } catch (PdfUnavailable) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('print.pdf_unavailable')]);

            return back();
        }

        return PrintController::download($pdf, Str::slug($document->title) ?: 'dokument');
    }

    /**
     * @return array<string, mixed>
     */
    public function textProps(Affair $affair, AffairDocument $document, Actor $actor, ?int $viewing): array
    {
        $guest = $actor instanceof Guest;
        $gate = Gate::forUser($actor);
        $old = $guest || $viewing === null || $viewing === $document->version ? null
            : $document->versions()->where('version', $viewing)->first();

        return [
            'affair' => ['id' => $affair->id, 'title' => $affair->title, 'shortNumber' => $affair->short_number],
            'document' => [
                'id' => $document->id,
                'title' => $document->title,
                'html' => $document->body_html ?? '',
                'json' => $document->body_json ?? TextDocuments::EMPTY,
                'version' => $document->version,
                'isBriefing' => $document->is_briefing,
                'updatedAt' => $document->updated_at?->toIso8601String(),
                'updatedBy' => $guest ? null : $document->updater?->name,
            ],
            // Guests read the current text only.
            'versions' => $guest ? [] : $document->versions()->with('author:id,name')->get()
                ->map(fn (AffairDocumentVersion $v) => [
                    'version' => $v->version,
                    'title' => $v->title,
                    'author' => $v->author?->name,
                    'createdAt' => $v->created_at?->toIso8601String(),
                    'restoredFrom' => $v->restored_from,
                ])->values(),
            'viewing' => $old === null ? null : [
                'version' => $old->version,
                'title' => $old->title,
                'html' => $this->texts->render($old->body_json)['html'],
            ],
            'can' => ['update' => $gate->allows('update', $document)],
        ];
    }

    public function destroy(Request $request, Workspace $workspace, Affair $affair, AffairDocument $document): RedirectResponse
    {
        Gate::authorize('delete', $document);

        // Deleting the model also deletes the file (media library).
        $document->delete();

        /** @var User $user */
        $user = $request->user();
        Audit::log('document.deleted', $document, ['affair_id' => $affair->id, 'title' => $document->title], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('affairs.documents.deleted')]);

        return back();
    }

    /**
     * A new, empty text document: it opens for writing.
     */
    private function storeText(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        $validated = $request->validate(['title' => ['required', 'string', 'max:255']]);

        /** @var User $user */
        $user = $request->user();
        $document = $this->texts->create($affair, $validated['title'], null, $user);
        $affair->touch();
        Audit::log('document.added', $document, ['affair_id' => $affair->id, 'title' => $document->title], $user);

        return redirect()->route('workspaces.affairs.documents.show', [$workspace, $affair, $document, 'edit' => 1]);
    }
}
