<?php

namespace App\Enums;

/**
 * What a display device shows (blueprint §10.2).
 */
enum DisplayLayout: string
{
    use HasOptions;

    case Auto = 'auto';
    case Unit = 'unit';
    case Results = 'results';
    case Schedule = 'schedule';
    case Message = 'message';
    case Idle = 'idle';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'Follow the action',
            self::Unit => 'One heat or flight',
            self::Results => 'Latest results',
            self::Schedule => 'Coming up',
            self::Message => 'Announcement',
            self::Idle => 'Logo and clock',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Auto => 'Shows whatever is running now; between races, the latest result.',
            self::Unit => 'Stays on the heat or flight you pick, from start list to result.',
            self::Results => 'Rotates through the most recent official results.',
            self::Schedule => 'The next events on the programme, with their times.',
            self::Message => 'Your own message in big letters.',
            self::Idle => 'The ARENA logo and the time of day.',
        };
    }
}
