<?php

namespace App\Events;

use App\Models\Display;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * The Broadcast console changed what a screen shows. Sent on the screen's
 * own channel, named by its secret token; the screen then fetches its state.
 */
final class DisplayUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly string $token,
        public readonly int $version,
    ) {}

    public static function announce(Display $display): void
    {
        // A screen still on the old token is told too, so it can show
        // that it has been unpaired.
        $tokens = array_unique(array_filter([$display->token, $display->getOriginal('token')]));
        $version = $display->version;

        DB::afterCommit(fn () => rescue(function () use ($tokens, $version) {
            foreach ($tokens as $token) {
                broadcast(new self((string) $token, $version));
            }
        }, null, false));
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel("display.{$this->token}")];
    }

    public function broadcastAs(): string
    {
        return 'display.updated';
    }

    /**
     * @return array{version: int}
     */
    public function broadcastWith(): array
    {
        return ['version' => $this->version];
    }
}
