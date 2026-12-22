<?php

namespace App\Http\Controllers\Concerns;

use App\Comments\CommentService;
use App\Contracts\Actor;
use App\Enums\CommentKind;
use App\Enums\ContactChannel;
use App\Enums\Stance;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\Parliament\Person;
use App\Models\Scenario;
use App\Models\Vote;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A new comment or contact log in an affair, by a member or a guest.
 */
trait StoresAffairComments
{
    protected function storeAffairComment(Request $request, Workspace $workspace, Affair $affair, Actor $actor): RedirectResponse
    {
        Gate::authorize('create', [Comment::class, $affair]);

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
            // The Entscheid whose page the comment was written on (D-103).
            'context_vote_id' => ['nullable', 'uuid'],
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

        $context = $this->commentContext($affair, $validated, $parent, $vote);

        app(CommentService::class)->create(
            $workspace,
            $affair,
            $validated['subject_type'],
            $validated['subject_id'],
            $validated['body'],
            $kind,
            $actor,
            $parent,
            [
                'date' => $validated['contact_date'] ?? null,
                'channel' => isset($validated['contact_channel']) ? ContactChannel::from($validated['contact_channel']) : null,
                'stance' => isset($validated['resulting_stance']) ? Stance::from($validated['resulting_stance']) : null,
                'vote' => $vote,
            ],
            $context,
        );

        return back();
    }

    /**
     * The Entscheid a comment belongs to (D-103, D-104): the one it is about,
     * the one of its scenario or thread, the one its Haltung goes to, or the
     * page it was written on. Content of a Kommissions-Entscheid stays in its
     * context: a Haltung for it is only taken from its own page, and nothing
     * from its page goes elsewhere.
     *
     * @param  array<string, mixed>  $validated
     */
    private function commentContext(Affair $affair, array $validated, ?Comment $parent, ?Vote $resulting): ?string
    {
        if ($parent !== null) {
            $context = $parent->context_vote_id;
        } else {
            $context = match ($validated['subject_type']) {
                'vote' => $validated['subject_id'],
                'scenario' => Scenario::query()->whereKey($validated['subject_id'])->value('vote_id'),
                default => null,
            };

            if ($context === null && ! empty($validated['context_vote_id'])) {
                $context = $affair->votes()->whereKey($validated['context_vote_id'])->value('id');
                if ($context === null) {
                    throw ValidationException::withMessages(['context_vote_id' => __('comments.invalid_vote')]);
                }
            }
        }

        $contextVote = $context === null ? null : Vote::withTrashed()->whereKey($context)->first();
        $inCommittee = $contextVote?->isCommitteeDecided() ?? false;

        if ($resulting !== null && ($resulting->isCommitteeDecided() || $inCommittee) && $resulting->id !== $context) {
            throw ValidationException::withMessages(['resulting_vote_id' => __('comments.committee_stance_elsewhere')]);
        }

        // A contact log with a Haltung belongs to that Entscheid, wherever
        // it was written (D-104). Replies keep their thread's context.
        if ($resulting !== null && $parent === null) {
            return $resulting->id;
        }

        return $context;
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
