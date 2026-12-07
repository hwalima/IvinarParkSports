<?php

namespace App\Enums;

/**
 * The state machine every heat or flight goes through (blueprint 05 §5).
 */
enum UnitStatus: string
{
    use HasOptions;

    case Scheduled = 'scheduled';
    case CallRoomOpen = 'call_room_open';
    case CallRoomClosed = 'call_room_closed';
    case InProgress = 'in_progress';
    case AwaitingPhotoFinish = 'awaiting_photo_finish';
    case Provisional = 'provisional';
    case Official = 'official';
    case UnderProtest = 'under_protest';
    case Final = 'final';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::CallRoomOpen => 'Call room open',
            self::CallRoomClosed => 'Call room closed',
            self::InProgress => 'In progress',
            self::AwaitingPhotoFinish => 'Awaiting photo finish',
            self::Provisional => 'Provisional',
            self::Official => 'Official',
            self::UnderProtest => 'Under protest',
            self::Final => 'Final',
            self::Published => 'Published',
        };
    }

    /**
     * Heats can be redrawn only before the call room opens.
     */
    public function allowsRedraw(): bool
    {
        return $this === self::Scheduled;
    }
}
