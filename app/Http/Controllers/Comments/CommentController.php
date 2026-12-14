<?php

namespace App\Http\Controllers\Comments;

use App\Comments\CommentService;
use App\Enums\CommentKind;
use App\Enums\ContactChannel;
use App\Enums\Stance;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\Parliament\Person;
use App\Models\Scenario;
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
    public function __construct(private readonly CommentService $comments) {}

    public function store(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('create', Comment::class);

        $validated = $request->validate([
            'subject_type' => ['required', Rule::in(Comment::SUBJECTS)],
            'subject_id' => ['required', 'string', 'max:64'],
            'parent_id' => ['nullable', 'uuid'],
            'kind' => ['required', Rule::enum(CommentKind::class)],
            'body' => ['required', 'array'],
            'contact_date' => ['nullable', 'required_if:kind,contact_log', 'date', 'before_or_equal:today'],
            'contact_channel' => ['nullable', 'required_if:kind,contact_log', Rule::enum(ContactChannel::class)],
            'resulting_stance' => ['nullable', Rule::enum(Stance::class)],
            'resulting_vote_id' => ['nullable', 'required_with:resulting_stance', 'uuid'],
        ]);

        $kind = CommentKind::from($validated['kind']);
        $this->ensureSubject($affair, $validated['subject_type'], $validated['subject_id']);

        if ($kind === CommentKind::ContactLog && $validated['subject_type'] !== 'person') {
            throw ValidationException::withMessages(['kind' => __('comments.contact_needs_person')]);
        }

        $parent = null;
        if (! empty($validated['parent_id'])) {
            // One level of replies: only top-level comments of this affair.
            $parent = Comment::query()->where('affair_id', $affair->id)->whereNull('parent_id')->whereKey($validated['parent_id'])->first();
            if ($parent === null) {
                throw ValidationException::withMessages(['parent_id' => __('comments.invalid_parent')]);
            }
        }

        $vote = null;
        if (! empty($validated['resulting_vote_id'])) {
            $vote = $affair->votes()->whereKey($validated['resulting_vote_id'])->first();
            if ($vote === null) {
                throw ValidationException::withMessages(['resulting_vote_id' => __('comments.invalid_vote')]);
            }
        }

        /** @var User $user */
        $user = $request->user();
        $this->comments->create(
            $workspace,
            $affair,
            $validated['subject_type'],
            $validated['subject_id'],
            $validated['body'],
            $kind,
            $user,
            $parent,
            [
                'date' => $validated['contact_date'] ?? null,
                'channel' => isset($validated['contact_channel']) ? ContactChannel::from($validated['contact_channel']) : null,
                'stance' => isset($validated['resulting_stance']) ? Stance::from($validated['resulting_stance']) : null,
                'vote' => $vote,
            ],
        );

        return back();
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

    /**
     * The subject must belong to the affair (a person may be any member).
     */
    private function ensureSubject(Affair $affair, string $type, string $id): void
    {
        $valid = match ($type) {
            'affair' => $id === $affair->id,
            'vote' => Vote::query()->where('affair_id', $affair->id)->whereKey($id)->exists(),
            'scenario' => Scenario::query()->whereKey($id)->whereHas('vote', fn ($q) => $q->where('affair_id', $affair->id))->exists(),
            'person' => ctype_digit($id) && Person::query()->whereKey((int) $id)->exists(),
            default => false,
        };

        if (! $valid) {
            throw ValidationException::withMessages(['subject_id' => __('comments.invalid_subject')]);
        }
    }
}
