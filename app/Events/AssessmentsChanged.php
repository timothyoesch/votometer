<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sent after every write to a scenario, so that other viewers update within
 * about a second (PLAN.md §6.2). Sent directly, not via the queue.
 */
class AssessmentsChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  list<array<string, mixed>>  $assessments
     */
    public function __construct(
        public string $scenarioId,
        public string $batchId,
        public array $assessments,
        public ?string $actorName,
        public ?string $actorKey,
        public bool $undo = false,
        /** @var list<string> Guests who get the change on their own channel. */
        private readonly array $guestIds = [],
    ) {}

    /**
     * Guests have a channel each, and the recipients are chosen per message:
     * a banned guest gets nothing more, even on an open connection (D-074).
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("scenario.{$this->scenarioId}"),
            ...array_map(fn (string $id) => new PrivateChannel("guest.{$id}"), $this->guestIds),
        ];
    }

    public function broadcastAs(): string
    {
        return 'assessments.changed';
    }
}
