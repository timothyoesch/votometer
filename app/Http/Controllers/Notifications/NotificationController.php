<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\Support\CommentText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The bell (D-107). Notifications store IDs only; text and place come from
 * the comment when shown, through the visibility scopes, so a deleted or
 * hidden comment shows nothing.
 */
class NotificationController extends Controller
{
    public const int LIMIT = 30;

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $notifications = $user->notifications()->latest()->limit(self::LIMIT)->get();

        $comments = Comment::withTrashed()->with('affair')
            ->whereIn('id', $notifications->pluck('data.comment_id')->filter())
            ->get()->keyBy('id');
        $workspaces = Workspace::query()->whereIn('id', $notifications->pluck('data.workspace_id')->filter())->pluck('name', 'id');

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items' => $notifications->map(function (DatabaseNotification $n) use ($comments, $workspaces) {
                /** @var array<string, mixed> $data */
                $data = $n->data;
                $comment = $comments->get($data['comment_id'] ?? '');

                return [
                    'id' => $n->id,
                    'kind' => $data['kind'] ?? null,
                    'author' => $data['author'] ?? null,
                    'workspace' => $workspaces->get($data['workspace_id'] ?? ''),
                    'where' => $comment === null ? null : CommentText::where($comment),
                    'excerpt' => $comment === null ? null : CommentText::excerpt($comment),
                    'gone' => $comment === null || $comment->trashed(),
                    'url' => $data['url'] ?? null,
                    'read' => $n->read_at !== null,
                    'at' => $n->created_at?->toIso8601String(),
                ];
            })->values(),
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $this->user($request)->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->json(['unread' => $this->user($request)->unreadNotifications()->count()]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread' => 0]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
