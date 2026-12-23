<?php

namespace App\Http\Controllers\Workspaces;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Workspaces\Trash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The trash (D-111): editors and owners restore, owners delete for good.
 */
class TrashController extends Controller
{
    public function __construct(private readonly Trash $trash) {}

    public function index(Request $request, Workspace $workspace): Response
    {
        $role = $this->role($request, $workspace);
        abort_unless(in_array($role, [WorkspaceRole::Owner, WorkspaceRole::Editor], true), 403);

        return Inertia::render('trash/Index', [
            'items' => $this->trash->items(),
            'days' => Trash::DAYS,
            'canPurge' => $role === WorkspaceRole::Owner,
        ]);
    }

    public function restore(Request $request, Workspace $workspace, string $item): RedirectResponse
    {
        abort_unless(in_array($this->role($request, $workspace), [WorkspaceRole::Owner, WorkspaceRole::Editor], true), 403);

        [$type, $id] = self::parse($item);
        $this->trash->restore($this->trash->find($type, $id), $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('trash.restored')]);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, string $item): RedirectResponse
    {
        abort_unless($this->role($request, $workspace) === WorkspaceRole::Owner, 403);

        [$type, $id] = self::parse($item);
        $this->trash->purge($this->trash->find($type, $id), $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('trash.purged')]);

        return back();
    }

    /**
     * «vote:uuid» → ['vote', 'uuid'].
     *
     * @return array{0: string, 1: string}
     */
    private static function parse(string $item): array
    {
        abort_unless(preg_match('/^(affair|vote|scenario|result):([0-9a-f-]{36})$/', $item, $m) === 1, 404);

        return [$m[1], $m[2]];
    }

    private function role(Request $request, Workspace $workspace): ?WorkspaceRole
    {
        return $this->user($request)->roleIn($workspace);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
