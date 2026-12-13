<?php

namespace App\Http\Controllers\Affairs;

use App\Enums\DocumentKind;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documents of an affair: PDF uploads on the private disk, served only
 * through this controller (PLAN.md §8), or links.
 */
class AffairDocumentController extends Controller
{
    public function store(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('create', AffairDocument::class);

        $validated = $request->validate([
            'kind' => ['required', Rule::enum(DocumentKind::class)],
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
     * Opens an uploaded PDF in the browser, or forwards to a linked document.
     */
    public function show(Workspace $workspace, Affair $affair, AffairDocument $document): Response
    {
        Gate::authorize('view', $document);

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
}
