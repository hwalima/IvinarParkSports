<?php

namespace App\Enums;

/**
 * A space booking (blueprint 09 §1). Holds pencil a space in and may clash
 * (shown as a warning); confirmed bookings may never overlap.
 */
enum BookingStatus: string
{
    use HasOptions;

    case Hold = 'hold';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Hold => 'Hold',
            self::Confirmed => 'Confirmed',
            self::Cancelled => 'Cancelled',
        };
    }
}
