<?php

namespace App\Events;

use App\Models\Unit;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * A small "this heat changed" ping. Screens and the public portal then
 * fetch the public snapshot, so nothing private ever goes over the socket.
 */
final class UnitUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly int $unitId,
        public readonly int $eventId,
        public readonly int $seq,
        public readonly string $status,
    ) {}

    /**
     * Announce a change once the transaction that made it has committed.
     * A broadcast that fails (Reverb stopped, no socket server on shared
     * hosting) is swallowed: it must never undo or delay a saved result.
     */
    public static function announce(Unit $unit): void
    {
        DB::afterCommit(fn () => rescue(function () use ($unit) {
            $unit->loadMissing('round.programmeItem');

            broadcast(new self($unit->id, $unit->round->programmeItem->event_id, $unit->seq, $unit->status->value));
        }, null, false));
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("unit.{$this->unitId}"),
            new Channel("meet.{$this->eventId}.public"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'unit.updated';
    }

    /**
     * @return array{unit: int, event: int, seq: int, status: string}
     */
    public function broadcastWith(): array
    {
        return ['unit' => $this->unitId, 'event' => $this->eventId, 'seq' => $this->seq, 'status' => $this->status];
    }
}
