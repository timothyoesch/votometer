<?php

namespace App\Http\Presenters;

use App\Comments\CommentFeed;
use App\Contracts\Actor;
use App\Enums\ContactChannel;
use App\Enums\Council;
use App\Enums\DocumentKind;
use App\Enums\MajorityRule;
use App\Enums\OurPosition;
use App\Enums\Stance;
use App\Enums\VoteKind;
use App\Http\Controllers\Comments\PersonController;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Label;
use App\Models\Parliament\OfficialChange;
use App\Models\Result;
use App\Models\Task;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Parliament\Roster;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Everything the affair page shows, for members and for guests of the affair
 * (D-071). Guests get nothing that points outside their affair.
 */
class AffairPage
{
    public function __construct(private readonly Roster $roster) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Workspace $workspace, Affair $affair, Actor $actor): array
    {
        $guest = $actor instanceof Guest;
        $gate = Gate::forUser($actor);

        $affair->load([
            'businessType', 'labels', 'topics', 'documents.media', 'votes.officialBill', 'votes.author', 'votes.committee', 'votes.result.officialVote', 'results.officialVote',
            'officialAffair.bills', 'officialAffair.rapporteurs.person', 'officialAffair.rapporteurs.bill',
            'officialAffair.relations',
        ]);

        $relations = $affair->officialAffair->relations ?? collect();
        // Guests don't learn which other affairs the workspace tracks.
        $tracked = $guest ? collect() : Affair::query()
            ->whereIn('short_number', $relations->pluck('related_short_number'))
            ->pluck('id', 'short_number');

        $canEdit = $gate->allows('update', $affair);
        $canManageGuests = $gate->allows('manageGuests', $affair);

        // Roll-up rule: all comments of the affair (PLAN.md §4.2).
        $feed = CommentFeed::forAffair($affair);

        return [
            'affair' => AffairPresenter::detail($affair),
            'comments' => CommentPresenter::threads(
                $feed->get(),
                $actor,
                $actor instanceof User ? $actor->roleIn($workspace) : null,
            ),
            // Guests can't mention people.
            'mentionable' => $guest ? [] : PersonController::mentionable($workspace),
            // «Betrifft Ratsmitglied» in the Diskussion (D-098): public data.
            'people' => $this->people(),
            'resultingVotes' => $this->resultingVotes($affair, $actor),
            'relations' => AffairPresenter::relations($relations, $tracked),
            'officialChanges' => self::officialChanges($affair),
            'inviteLinks' => $canManageGuests ? $this->inviteLinks($affair) : [],
            'options' => [
                'documentKinds' => DocumentKind::options(),
                'voteKinds' => VoteKind::options(),
                'councils' => Council::options(),
                'positions' => OurPosition::options(),
                'majorityRules' => MajorityRule::options(),
                'stances' => Stance::options(),
                'channels' => ContactChannel::options(),
                'labels' => $guest ? [] : $workspace->labels->map(AffairPresenter::label(...)),
            ],
            'can' => [
                'update' => $canEdit,
                'createLabels' => $gate->allows('create', Label::class),
                'delete' => $gate->allows('delete', $affair),
                'createVotes' => $canEdit,
                'addResults' => $gate->allows('create', [Result::class, $affair]),
                'manageDocuments' => $canEdit,
                'manageGuests' => $canManageGuests,
                'comment' => $gate->allows('create', [Comment::class, $affair]),
            ],
            // Tasks of the Geschäft, outside every Kommission like the Diskussion (D-108).
            'tasks' => $guest ? [] : TaskPresenter::list(Task::query()->outsideCommittees()->where('affair_id', $affair->id), $actor),
            'canCreateTasks' => $gate->allows('create', Task::class),
            // Follow for the digest (D-107); guests get no notifications.
            'following' => $actor instanceof User
                ? DB::table('affair_followers')->where('affair_id', $affair->id)->where('user_id', $actor->id)->exists()
                : null,
        ];
    }

    /**
     * Today's members of both councils, to pick in the composer.
     *
     * @return list<array{value: string, label: string, description: string}>
     */
    private function people(): array
    {
        $today = CarbonImmutable::today();

        return array_values(collect(Council::cases())
            ->flatMap(fn (Council $council) => PersonOptions::members($this->roster, $council, $today))
            ->sortBy('label', SORT_LOCALE_STRING)
            ->all());
    }

    /**
     * Votes whose main scenario can take the Haltung that resulted from a
     * contact: no result yet, and the actor may assess.
     *
     * @return list<array{id: string, label: string}>
     */
    private function resultingVotes(Affair $affair, Actor $actor): array
    {
        $gate = Gate::forUser($actor);

        return array_values($affair->votes
            ->filter(function (Vote $vote) use ($gate, $affair) {
                // The Diskussion is outside every Kommission (D-103).
                if ($vote->hasResult() || $vote->isCommitteeDecided()) {
                    return false;
                }
                $main = $vote->scenarios()->where('is_main', true)->first();

                return $main === null ? $gate->allows('update', $affair) : $gate->allows('assess', $main);
            })
            ->map(fn (Vote $vote) => ['id' => $vote->id, 'label' => "{$vote->council->value} – {$vote->title}"])
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function inviteLinks(Affair $affair): array
    {
        return array_values($affair->inviteLinks()
            ->with(['creator', 'guests' => fn ($q) => $q->with('claimedBy')->latest('last_seen_at')])
            ->latest()
            ->get()
            ->map(fn (InviteLink $link) => [
                'id' => $link->id,
                'label' => $link->label,
                'role' => $link->role->value,
                'roleLabel' => $link->role->label(),
                'maxUses' => $link->max_uses,
                'useCount' => $link->use_count,
                'expiresAt' => $link->expires_at?->toIso8601String(),
                'createdAt' => $link->created_at?->toIso8601String(),
                'createdBy' => $link->creator?->name,
                'status' => match (true) {
                    $link->isRevoked() => 'revoked',
                    $link->isExpired() => 'expired',
                    $link->isFull() => 'full',
                    default => 'open',
                },
                'guests' => $link->guests->map(fn (Guest $guest) => [
                    'id' => $guest->id,
                    'name' => $guest->display_name,
                    'lastSeenAt' => $guest->last_seen_at?->toIso8601String(),
                    'banned' => $guest->banned_at !== null,
                    'claimedBy' => $guest->claimedBy?->name,
                    'claimed' => $guest->claimed_at !== null,
                ])->values()->all(),
            ])->all());
    }

    /**
     * «Verlauf (offizielle Daten)» (D-094). Only what was found after the
     * workspace started tracking the affair: older entries would show that
     * another workspace tracked it before.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function officialChanges(Affair $affair): array
    {
        if ($affair->official_affair_id === null) {
            return [];
        }

        return OfficialChange::query()
            ->where('official_affair_id', $affair->official_affair_id)
            ->where('detected_at', '>=', $affair->created_at)
            ->orderByDesc('detected_at')->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (OfficialChange $change) => [
                'id' => $change->id,
                'kind' => $change->kind->value,
                'kindLabel' => $change->kind->label(),
                'summary' => $change->summary(),
                // The source's date if it names one, else the day it was found.
                'date' => ($change->occurred_on ?? $change->detected_at)->toDateString(),
            ])
            ->values()
            ->all();
    }
}
