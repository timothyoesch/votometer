<?php

namespace App\Tally;

use App\Contracts\Actor;
use App\Enums\AssessmentSource;
use App\Enums\Confidence;
use App\Enums\Stance;
use App\Events\AssessmentsChanged;
use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Guest;
use App\Models\Scenario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The only way to change assessments (PLAN.md §3.5). Every change writes an
 * event with old and new values (D-021); one call is one batch, which can be
 * undone as a whole. Other viewers get the change via Reverb.
 */
class AssessmentService
{
    /** Payload budget per broadcast; Reverb's default limit is 10'000 bytes. */
    private const MAX_MESSAGE_BYTES = 7000;

    /**
     * @param  list<AssessmentChange>  $changes
     * @return array{batch_id: string, changed: list<array<string, mixed>>}
     */
    public function apply(Scenario $scenario, array $changes, Actor $actor, ?string $undoOf = null): array
    {
        $batchId = (string) Str::uuid7();

        $changed = DB::transaction(function () use ($scenario, $changes, $actor, $batchId, $undoOf) {
            // Serialise writes per scenario; also re-reads the lock state.
            $locked = Scenario::query()->whereKey($scenario->id)->lockForUpdate()->firstOrFail();

            if ($locked->isLocked()) {
                throw new ScenarioLockedException(__($locked->isFrozen() ? 'results.frozen' : 'tally.locked'));
            }

            $byPerson = [];
            foreach ($changes as $change) {
                $byPerson[$change->personId] = $change; // last change per member wins
            }

            $assessments = Assessment::query()
                ->where('scenario_id', $scenario->id)
                ->whereIn('person_id', array_keys($byPerson))
                ->lockForUpdate()
                ->get()
                ->keyBy('person_id');

            if ($assessments->count() !== count($byPerson)) {
                throw ValidationException::withMessages(['changes' => __('tally.unknown_member')]);
            }

            $changed = [];

            foreach ($byPerson as $personId => $change) {
                /** @var Assessment $assessment */
                $assessment = $assessments[$personId];
                $old = $this->values($assessment);

                $assessment->stance = $change->stance ?? $assessment->stance;
                if ($change->confidence !== AssessmentChange::KEEP) {
                    $assessment->confidence = $change->confidence instanceof Confidence ? $change->confidence : ($change->confidence === null ? null : Confidence::from($change->confidence));
                }
                if ($change->source !== AssessmentChange::KEEP) {
                    $assessment->source = $change->source instanceof AssessmentSource ? $change->source : ($change->source === null ? null : AssessmentSource::from($change->source));
                }
                if ($change->note !== AssessmentChange::KEEP) {
                    $note = $change->note === null ? null : trim($change->note);
                    $assessment->note = $note === '' ? null : $note;
                }

                $new = $this->values($assessment);

                if ($old === $new) {
                    continue;
                }

                $assessment->setActor('updated_by', $actor);
                $assessment->save();

                $event = new AssessmentEvent([
                    'scenario_id' => $scenario->id,
                    'person_id' => $personId,
                    'batch_id' => $batchId,
                    'undo_of_batch_id' => $undoOf,
                    'old_stance' => $old['stance'],
                    'new_stance' => $new['stance'],
                    'old_confidence' => $old['confidence'],
                    'new_confidence' => $new['confidence'],
                    'old_source' => $old['source'],
                    'new_source' => $new['source'],
                    'old_note' => $old['note'],
                    'new_note' => $new['note'],
                ]);
                $event->workspace_id = $scenario->workspace_id;
                $event->setActor('actor', $actor);
                $event->save();

                $changed[] = self::payload($assessment);
            }

            if ($changed !== []) {
                $scenario->touch();
            }

            return $changed;
        });

        if ($changed !== []) {
            DB::afterCommit(fn () => $this->broadcast($scenario, $batchId, $changed, $actor, $undoOf !== null));
        }

        return ['batch_id' => $batchId, 'changed' => $changed];
    }

    /**
     * Restores the values from before a batch. Members changed again since
     * the batch are skipped, so nobody's later work is overwritten.
     *
     * @return array{batch_id: string, changed: list<array<string, mixed>>, skipped: list<int>}
     */
    public function undo(Scenario $scenario, string $batchId, Actor $actor): array
    {
        $events = AssessmentEvent::query()
            ->where('scenario_id', $scenario->id)
            ->where('batch_id', $batchId)
            ->get();

        if ($events->isEmpty() || AssessmentEvent::query()->where('scenario_id', $scenario->id)->where('undo_of_batch_id', $batchId)->exists()) {
            throw ValidationException::withMessages(['batch' => __('tally.undo_unavailable')]);
        }

        $current = Assessment::query()->where('scenario_id', $scenario->id)->whereIn('person_id', $events->pluck('person_id'))->get()->keyBy('person_id');

        $changes = [];
        $skipped = [];

        foreach ($events as $event) {
            $now = $current[$event->person_id] ?? null;
            $expected = ['stance' => $event->new_stance, 'confidence' => $event->new_confidence, 'source' => $event->new_source, 'note' => $event->new_note];

            if ($now === null || $this->values($now) !== $expected) {
                $skipped[] = $event->person_id;

                continue;
            }

            $changes[] = new AssessmentChange(
                $event->person_id,
                Stance::from($event->old_stance),
                $event->old_confidence,
                $event->old_source,
                $event->old_note,
            );
        }

        return [...$this->apply($scenario, $changes, $actor, undoOf: $batchId), 'skipped' => $skipped];
    }

    /**
     * Sends the changes to other viewers. Reverb accepts messages up to 10 KB,
     * so large batches (e.g. a parl-group line for 70 members) go out in
     * several messages. The data is saved already: a failed broadcast is
     * logged, but never fails the request (viewers catch up on reload).
     *
     * @param  list<array<string, mixed>>  $changed
     */
    private function broadcast(Scenario $scenario, string $batchId, array $changed, Actor $actor, bool $undo): void
    {
        // Guests never see Kommission content, not even live (D-103).
        $guestIds = $scenario->vote->isCommitteeDecided() ? [] : array_values(Guest::query()->active()->where('affair_id', $scenario->vote->affair_id)
            ->where('last_seen_at', '>', now()->subDay())->pluck('id')->all());

        foreach (self::chunks($changed) as $chunk) {
            try {
                broadcast(new AssessmentsChanged(
                    $scenario->id, $batchId, $chunk, $actor->actorName(), $actor->actorType().':'.$actor->actorKey(), $undo, $guestIds,
                ))->toOthers();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Splits the payload into parts of at most MAX_MESSAGE_BYTES (JSON).
     *
     * @param  list<array<string, mixed>>  $changed
     * @return list<list<array<string, mixed>>>
     */
    public static function chunks(array $changed): array
    {
        $chunks = [];
        $current = [];
        $size = 0;

        foreach ($changed as $row) {
            $rowSize = strlen((string) json_encode($row)) + 1;

            if ($current !== [] && $size + $rowSize > self::MAX_MESSAGE_BYTES) {
                $chunks[] = $current;
                $current = [];
                $size = 0;
            }

            $current[] = $row;
            $size += $rowSize;
        }

        if ($current !== []) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * @return array{stance: string, confidence: string|null, source: string|null, note: string|null}
     */
    private function values(Assessment $assessment): array
    {
        return [
            'stance' => $assessment->stance->value,
            'confidence' => $assessment->confidence?->value,
            'source' => $assessment->source?->value,
            'note' => $assessment->note,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(Assessment $assessment): array
    {
        return [
            'person_id' => $assessment->person_id,
            'stance' => $assessment->stance->value,
            'confidence' => $assessment->confidence?->value,
            'source' => $assessment->source?->value,
            'note' => $assessment->note,
            'off_roster' => $assessment->off_roster,
            'updated_at' => $assessment->updated_at?->toIso8601String(),
        ];
    }
}
