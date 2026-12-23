<?php

namespace App\Http\Controllers\Workspaces;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Jobs\Workspaces\ExportWorkspaceJob;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceExport;
use App\Support\Audit;
use App\Workspaces\WorkspaceDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Daten» (D-111): export the workspace, delete it. Owners only.
 */
class DataController extends Controller
{
    public function show(Request $request, Workspace $workspace): Response
    {
        $this->owner($request, $workspace);

        return Inertia::render('workspaces/Data', [
            'exports' => $workspace->exports()->with('requester:id,name')->latest()->limit(10)->get()
                ->map(fn (WorkspaceExport $e) => [
                    'id' => $e->id,
                    'status' => $e->expires_at?->isPast() ? 'expired' : $e->status,
                    'requestedBy' => $e->requester?->name,
                    'createdAt' => $e->created_at?->toIso8601String(),
                    'expiresAt' => $e->expires_at?->toIso8601String(),
                    'size' => $e->size,
                ])->values(),
            'deletionDays' => WorkspaceDeletion::DAYS,
        ]);
    }

    public function export(Request $request, Workspace $workspace): RedirectResponse
    {
        $user = $this->owner($request, $workspace);

        if ($workspace->exports()->where('status', 'pending')->where('created_at', '>', now()->subHour())->exists()) {
            throw ValidationException::withMessages(['export' => __('exports.running')]);
        }

        $export = new WorkspaceExport;
        $export->workspace_id = $workspace->id;
        $export->requested_by = $user->id;
        $export->save();

        Audit::log('workspace.export_requested', $workspace, ['export_id' => $export->id], $user);
        ExportWorkspaceJob::dispatch($export->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('exports.started')]);

        return back();
    }

    /**
     * The signed link from the e-mail; also only for owners who are signed in.
     */
    public function download(Request $request, Workspace $workspace, WorkspaceExport $export): StreamedResponse
    {
        $user = $this->owner($request, $workspace);
        abort_unless($export->status === 'ready' && $export->path !== null && ! $export->expires_at?->isPast(), 410, __('exports.expired'));

        Audit::log('workspace.export_downloaded', $workspace, ['export_id' => $export->id], $user);

        return Storage::disk(WorkspaceExport::DISK)->download($export->path, "votometer-{$workspace->slug}-".$export->created_at?->format('Y-m-d').'.zip', [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Type the name, confirm with a second factor; then locked (D-111).
     */
    public function destroy(Request $request, Workspace $workspace, WorkspaceDeletion $deletion): RedirectResponse
    {
        $user = $this->owner($request, $workspace);
        $data = $request->validate(['name' => ['required', 'string'], 'code' => ['required', 'string', 'max:64']]);

        if ($data['name'] !== $workspace->name) {
            throw ValidationException::withMessages(['name' => __('workspaces.deletion.wrong_name')]);
        }
        if (! $user->hasEnabledTwoFactorAuthentication() || $user->two_factor_confirmed_at === null) {
            throw ValidationException::withMessages(['code' => __('workspaces.deletion.two_factor_needed')]);
        }
        if (! $this->validCode($user, trim($data['code']))) {
            throw ValidationException::withMessages(['code' => __('workspaces.deletion.wrong_code')]);
        }

        $deletion->request($workspace, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.deletion.requested', ['days' => WorkspaceDeletion::DAYS])]);

        return to_route('workspaces.index');
    }

    private function validCode(User $user, string $code): bool
    {
        if (app(TwoFactorAuthenticationProvider::class)->verify(Fortify::currentEncrypter()->decrypt((string) $user->two_factor_secret), $code)) {
            return true;
        }

        $recovery = collect($user->recoveryCodes())->first(fn (string $c) => hash_equals($c, $code));
        if ($recovery !== null) {
            $user->replaceRecoveryCode($recovery);

            return true;
        }

        return false;
    }

    private function owner(Request $request, Workspace $workspace): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->roleIn($workspace) === WorkspaceRole::Owner, 403);

        return $user;
    }
}
