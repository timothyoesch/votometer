<?php

namespace App\Workspaces;

use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The trash of a workspace (D-111): deleted Geschäfte, Entscheide,
 * scenarios and results. Listed is what someone deleted, not what went
 * along with its parent; restoring the parent brings that back. After
 * 30 days everything is deleted for good.
 */
class Trash
{
    public const int DAYS = 30;

    public const array TYPES = ['affair' => Affair::class, 'vote' => Vote::class, 'scenario' => Scenario::class, 'result' => Result::class];

    /**
     * Everything that can be restored on its own: its parents still exist.
     * The scopes apply, so Kommission content only for those who see it.
     *
     * @return list<array<string, mixed>>
     */
    public function items(): array
    {
        $rows = (new Collection)
            ->concat(Affair::onlyTrashed()->get()->map(fn (Affair $a) => $this->row('affair', $a, self::affairLabel($a), null)))
            ->concat(Vote::onlyTrashed()->whereHas('affair')->with('affair')->get()
                ->map(fn (Vote $v) => $this->row('vote', $v, "{$v->council->value} – {$v->title}", self::affairLabel($v->affair))))
            ->concat(Scenario::onlyTrashed()->whereHas('vote', fn ($q) => $q->whereHas('affair'))->with('vote.affair')->get()
                ->map(fn (Scenario $s) => $this->row('scenario', $s, $s->name, self::affairLabel($s->vote->affair).' · '.$s->vote->title)))
            ->concat(Result::onlyTrashed()->whereHas('affair')->with('affair')->get()
                ->map(fn (Result $r) => $this->row('result', $r, $r->title, self::affairLabel($r->affair))));

        $names = User::query()->whereIn('id', $rows->pluck('deletedById')->filter()->unique())->pluck('name', 'id');

        return array_values($rows->sortByDesc('deletedAt')
            ->map(fn (array $row) => [...$row, 'deletedBy' => $names[$row['deletedById']] ?? null])
            ->all());
    }

    public function find(string $type, string $id): Model
    {
        $class = self::TYPES[$type] ?? abort(404);

        return $class::onlyTrashed()->findOrFail($id);
    }

    /**
     * Back where it was. Refused if something took its place meanwhile.
     */
    public function restore(Model $item, User $by): void
    {
        if ($item instanceof Affair && $item->official_affair_id !== null
            && Affair::query()->where('official_affair_id', $item->official_affair_id)->exists()) {
            throw ValidationException::withMessages(['item' => __('trash.errors.affair_again')]);
        }

        if ($item instanceof Result && Result::query()->where('affair_id', $item->affair_id)->where('official_vote_id', $item->official_vote_id)->exists()) {
            throw ValidationException::withMessages(['item' => __('trash.errors.result_again')]);
        }

        // A parent deleted meanwhile: restore that first.
        $parentGone = match (true) {
            $item instanceof Vote, $item instanceof Result => ! Affair::query()->whereKey($item->affair_id)->exists(),
            $item instanceof Scenario => ! Vote::query()->whereKey($item->vote_id)->whereHas('affair')->exists(),
            default => false,
        };
        if ($parentGone) {
            throw ValidationException::withMessages(['item' => __('trash.errors.parent_gone')]);
        }

        /** @var Affair|Vote|Scenario|Result $item */
        $item->restoreFromTrash();
        Audit::log(self::type($item).'.restored', $item, [], $by);
    }

    /**
     * Gone for good, with what belongs to it (database cascades) and the
     * files of its documents.
     */
    public function purge(Model $item, ?User $by = null): void
    {
        /** @var Affair|Vote|Scenario|Result $item */
        if ($item instanceof Affair) {
            // Through the model, so the uploaded files go too.
            AffairDocument::query()->withoutGlobalScopes()->where('affair_id', $item->id)->get()->each->delete();
        }

        $type = self::type($item);
        $id = $item->getKey();
        $item->forceDelete();

        if ($by !== null) {
            Audit::log("{$type}.purged", null, ["{$type}_id" => $id], $by);
        }
    }

    /**
     * Everything deleted more than 30 days ago, in every workspace.
     */
    public function purgeExpired(): int
    {
        $before = CarbonImmutable::now()->subDays(self::DAYS);
        $count = 0;

        foreach (self::TYPES as $class) {
            $class::onlyTrashed()->withoutGlobalScopes()->where('deleted_at', '<', $before)->get()
                ->each(function (Model $item) use (&$count) {
                    // Gone with its parent already.
                    if ($item->getConnection()->table($item->getTable())->where('id', $item->getKey())->exists()) {
                        $this->purge($item);
                        $count++;
                    }
                });
        }

        return $count;
    }

    public static function type(Model $item): string
    {
        return (string) array_search($item::class, self::TYPES, true);
    }

    private static function affairLabel(?Affair $affair): string
    {
        return $affair === null ? '–' : trim(($affair->short_number ?? '').' '.$affair->title);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $type, Model $item, string $title, ?string $context): array
    {
        /** @var CarbonImmutable $deletedAt */
        $deletedAt = $item->getAttribute('deleted_at');

        return [
            'key' => "{$type}:{$item->getKey()}",
            'type' => $type,
            'title' => $title,
            'context' => $context,
            'deletedAt' => $deletedAt->toIso8601String(),
            'purgeOn' => $deletedAt->addDays(self::DAYS)->toDateString(),
            'deletedById' => $item->getAttribute('deleted_by'),
        ];
    }
}
