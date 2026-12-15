<?php

namespace App\Http\Controllers\Comments;

use App\Comments\CommentService;
use App\Enums\CommentKind;
use App\Enums\ContactChannel;
use App\Enums\Stance;
use App\Http\Controllers\Concerns\StoresAffairComments;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\Parliament\Person;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CommentController extends Controller
{
    use StoresAffairComments;

    public function __construct(private readonly CommentService $comments) {}

    public function store(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->storeAffairComment($request, $workspace, $affair, $user);
    }

    /**
     * A general note or contact log about a member, outside any affair (D-058).
     * No resulting stance: that needs a vote.
     */
    public function storeForPerson(Request $request, Workspace $workspace, Person $person): RedirectResponse
    {
        Gate::authorize('create', Comment::class);

        $validated = $request->validate([
            'parent_id' => ['nullable', 'uuid'],
            'kind' => ['required', Rule::enum(CommentKind::class)],
            'body' => ['required', 'array'],
            'contact_date' => ['nullable', 'required_if:kind,contact_log', 'date', 'before_or_equal:today'],
            'contact_channel' => ['nullable', 'required_if:kind,contact_log', Rule::enum(ContactChannel::class)],
        ]);

        $parent = null;
        if (! empty($validated['parent_id'])) {
            $parent = Comment::query()
                ->whereNull('affair_id')->whereNull('parent_id')
                ->where('commentable_type', 'person')->where('commentable_id', (string) $person->id)
                ->whereKey($validated['parent_id'])->first();
            if ($parent === null) {
                throw ValidationException::withMessages(['parent_id' => __('comments.invalid_parent')]);
            }
        }

        /** @var User $user */
        $user = $request->user();
        $this->comments->create(
            $workspace,
            null,
            'person',
            (string) $person->id,
            $validated['body'],
            CommentKind::from($validated['kind']),
            $user,
            $parent,
            [
                'date' => $validated['contact_date'] ?? null,
                'channel' => isset($validated['contact_channel']) ? ContactChannel::from($validated['contact_channel']) : null,
            ],
        );

        return back();
    }

    public function update(Request $request, Workspace $workspace, Comment $comment): RedirectResponse
    {
        Gate::authorize('update', $comment);

        $body = $request->validate(['body' => ['required', 'array']])['body'];

        /** @var User $user */
        $user = $request->user();
        $this->comments->update($comment, $body, $user);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Comment $comment): RedirectResponse
    {
        Gate::authorize('delete', $comment);

        /** @var User $user */
        $user = $request->user();
        $this->comments->delete($comment, $user);

        return back();
    }
}
