<?php

namespace App\Http\Controllers\Tally;

use App\Http\Controllers\Controller;
use App\Http\Presenters\VotePrint;
use App\Models\Affair;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Pdf\Gotenberg;
use App\Pdf\PdfUnavailable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The print view of an Entscheid (D-108): an A4 page for the browser, and
 * the same HTML as a PDF through Gotenberg (D-099).
 */
class PrintController extends Controller
{
    public function __construct(private readonly VotePrint $print, private readonly Gotenberg $gotenberg) {}

    public function show(Request $request, Workspace $workspace, Affair $affair, Vote $vote): Response
    {
        Gate::authorize('view', $vote);
        $scenario = $this->scenario($request, $vote);

        return $this->page($this->html($request, $affair, $vote, $scenario, forPdf: false));
    }

    public function pdf(Request $request, Workspace $workspace, Affair $affair, Vote $vote): Response|RedirectResponse
    {
        Gate::authorize('view', $vote);
        $scenario = $this->scenario($request, $vote);

        try {
            $pdf = $this->gotenberg->render($this->html($request, $affair, $vote, $scenario, forPdf: true));
        } catch (PdfUnavailable) {
            return to_route('workspaces.affairs.votes.print', [$workspace, $affair, $vote, 'scenario' => $scenario?->id])
                ->with('pdf_unavailable', true);
        }

        return self::download($pdf, Str::slug(($affair->short_number ?? '').' '.$vote->title) ?: 'entscheid');
    }

    public static function download(string $pdf, string $name): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function scenario(Request $request, Vote $vote): ?Scenario
    {
        $id = $request->query('scenario');

        return is_string($id) && Str::isUuid($id) ? Scenario::query()->where('vote_id', $vote->id)->findOrFail($id) : null;
    }

    private function html(Request $request, Affair $affair, Vote $vote, ?Scenario $scenario, bool $forPdf): string
    {
        /** @var User $user */
        $user = $request->user();
        $data = $this->print->data($affair, $vote, $scenario, $user);

        return view('print.vote', [
            ...$data,
            'forPdf' => $forPdf,
            'pdfUrl' => $this->gotenberg->enabled()
                ? route('workspaces.affairs.votes.print.pdf', [$affair->workspace, $affair, $vote, 'scenario' => $data['scenario']->id])
                : null,
        ])->render();
    }

    private function page(string $html): Response
    {
        return response($html, 200, ['Cache-Control' => 'private, no-store']);
    }
}
